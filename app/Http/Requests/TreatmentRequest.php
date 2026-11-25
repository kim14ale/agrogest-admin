<?php

namespace App\Http\Requests;

use App\Models\Animal;
use App\Models\Medicine;
use App\Models\Parameter;
use App\Services\PerformanceService;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * 🚨 Tratamiento veterinario: el servidor valida el intervalo mínimo entre
 * dosis, el stock y el Índice de Carga Sanitaria antes de guardar.
 * La dosis, el costo y el fin del retiro NO los escribe el usuario: los calcula el Core.
 */
class TreatmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $core = app(PerformanceService::class);
        $animal = Animal::with(['weighings', 'treatments.medicine'])->find($this->input('animal_id'));
        $medicine = Medicine::find($this->input('medicine_id'));
        $applied = strtotime((string) $this->input('applied_at')) ? Carbon::parse($this->input('applied_at')) : null;

        return [
            'lot_id' => ['required', 'integer', 'exists:lots,id'],
            'animal_id' => [
                'required', 'integer', 'exists:animals,id',
                function (string $attr, $value, Closure $fail) use ($animal) {
                    if (! $animal) {
                        return;
                    }
                    if ((int) $animal->lot_id !== (int) $this->input('lot_id')) {
                        $fail('El animal seleccionado no pertenece al lote elegido.');
                    }
                    if (! $animal->isActive()) {
                        $fail("No se puede tratar un animal con estado \"{$animal->status}\".");
                    }
                },
            ],
            'medicine_id' => [
                'required', 'integer', 'exists:medicines,id',
                // Intervalo mínimo entre dosis del mismo medicamento.
                function (string $attr, $value, Closure $fail) use ($animal, $medicine, $applied) {
                    if (! $animal || ! $medicine || ! $applied) {
                        return;
                    }
                    $last = $animal->treatments->where('medicine_id', $medicine->id)
                        ->filter(fn ($t) => $t->applied_at->lte($applied))->sortBy('applied_at')->last();
                    if ($last && $last->applied_at->diffInDays($applied) < $medicine->min_interval_days) {
                        $fail(sprintf('No ha pasado el intervalo mínimo: la última dosis de %s fue el %s y deben pasar %d días.',
                            $medicine->name, $last->applied_at->format('d/m/Y'), $medicine->min_interval_days));
                    }
                },
                // Stock suficiente para la dosis calculada.
                function (string $attr, $value, Closure $fail) use ($core, $animal, $medicine, $applied) {
                    if (! $animal || ! $medicine || ! $applied) {
                        return;
                    }
                    $dose = $core->dose($core->weightAt($animal, $applied), $medicine);
                    if ($medicine->stock < $dose) {
                        $fail(sprintf('Stock insuficiente: la dosis es %.2f ml y hay %.2f ml.', $dose, $medicine->stock));
                    }
                },
            ],
            'applied_at' => [
                'required', 'date', 'before_or_equal:today',
                function (string $attr, $value, Closure $fail) use ($animal, $applied) {
                    if ($animal && $applied && $applied->lt($animal->entry_date)) {
                        $fail('La fecha no puede ser anterior al ingreso del animal ('.$animal->entry_date->format('d/m/Y').').');
                    }
                },
            ],
            'diagnosis' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }

    /**
     * Se ejecuta siempre después de las reglas: si el ICS (con este tratamiento)
     * supera el umbral, el veterinario debe confirmar que revisó al animal.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $core = app(PerformanceService::class);
            $animal = Animal::with(['weighings', 'treatments.medicine'])->find($this->input('animal_id'));
            $medicine = Medicine::find($this->input('medicine_id'));
            $applied = Carbon::parse($this->input('applied_at'));
            $threshold = (float) Parameter::get('ics_threshold', 6);
            $ics = $core->ics($animal, $applied, [[$medicine->healthWeight(), $applied]]);

            if ($ics > $threshold && ! $this->boolean('confirm_ics')) {
                $validator->errors()->add('confirm_ics', sprintf(
                    'El ICS quedaría en %.2f (umbral %s): el animal ya recibió muchos medicamentos. Marque la casilla para confirmar que fue revisado por el veterinario.',
                    $ics, $threshold
                ));
            }
        }];
    }

    public function attributes(): array
    {
        return ['lot_id' => 'lote', 'animal_id' => 'animal', 'medicine_id' => 'medicamento', 'applied_at' => 'fecha de aplicación', 'diagnosis' => 'diagnóstico'];
    }
}
