<?php

namespace App\Http\Requests;

use App\Models\Animal;
use App\Models\Parameter;
use App\Rules\EcuadorianId;
use App\Services\PerformanceService;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * 🚨 Venta de un animal. El servidor:
 *  - BLOQUEA la venta si el animal tiene un período de retiro activo (carne con residuos).
 *  - Valida la cédula o RUC del comprador con su dígito verificador.
 *  - Comprueba que el peso de venta sea coherente con el último pesaje.
 *  - Calcula el total (peso × precio); el usuario no lo escribe.
 */
class SaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['buyer_id_number' => preg_replace('/\D/', '', (string) $this->input('buyer_id_number'))]);
    }

    public function rules(): array
    {
        $animal = Animal::with(['weighings'])->find($this->input('animal_id'));
        $date = strtotime((string) $this->input('sold_at')) ? Carbon::parse($this->input('sold_at')) : null;

        return [
            'lot_id' => ['required', 'integer', 'exists:lots,id'],
            'animal_id' => [
                'required', 'integer', 'exists:animals,id',
                'unique:sales,animal_id',
                function (string $attr, $value, Closure $fail) use ($animal) {
                    if (! $animal) {
                        return;
                    }
                    if ((int) $animal->lot_id !== (int) $this->input('lot_id')) {
                        $fail('El animal seleccionado no pertenece al lote elegido.');
                    } elseif (! $animal->isActive()) {
                        $fail("No se puede vender un animal con estado \"{$animal->status}\".");
                    }
                },
            ],
            'sold_at' => [
                'required', 'date', 'before_or_equal:today',
                function (string $attr, $value, Closure $fail) use ($animal, $date) {
                    if ($animal && $date && $date->lt($animal->entry_date)) {
                        $fail('La fecha de venta no puede ser anterior al ingreso del animal.');
                    }
                },
            ],
            'weight_kg' => [
                'required', 'numeric', 'between:30,1200',
                // Coherencia con el último pesaje (mismo límite diario que en los pesajes).
                function (string $attr, $value, Closure $fail) use ($animal, $date) {
                    if (! $animal || ! $date || ! is_numeric($value)) {
                        return;
                    }
                    $core = app(PerformanceService::class);
                    $last = $animal->weighings->filter(fn ($w) => $w->weighed_at->lte($date))->sortBy('weighed_at')->last();
                    $prevWeight = $core->weightAt($animal, $date);
                    $days = max(1, ($last?->weighed_at ?? $animal->entry_date)->diffInDays($date));
                    $max = (float) Parameter::get('max_daily_change_kg', 3);
                    if (abs($value - $prevWeight) / $days > $max) {
                        $fail(sprintf('El peso de venta no es coherente con el último pesaje (%.1f kg): no puede cambiar más de %.1f kg por día.', $prevWeight, $max));
                    }
                },
            ],
            'price_per_kg' => ['required', 'numeric', 'between:0.5,10'],
            'buyer_name' => ['required', 'string', 'min:3', 'max:100'],
            'buyer_id_number' => ['required', new EcuadorianId()],
        ];
    }

    /** Bloqueo por período de retiro: se revisa siempre, después de las reglas. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $animal = Animal::with('treatments.medicine')->find($this->input('animal_id'));
            $w = app(PerformanceService::class)->activeWithdrawal($animal, Carbon::parse($this->input('sold_at')));
            if ($w) {
                $validator->errors()->add('animal_id', sprintf(
                    'VENTA BLOQUEADA: el animal recibió %s el %s y su carne no es apta hasta el %s (período de retiro).',
                    $w->medicine->name, $w->applied_at->format('d/m/Y'), $w->withdrawal_until->format('d/m/Y')
                ));
            }
        }];
    }

    public function messages(): array
    {
        return ['animal_id.unique' => 'Este animal ya fue vendido.'];
    }

    public function attributes(): array
    {
        return [
            'lot_id' => 'lote', 'animal_id' => 'animal', 'sold_at' => 'fecha de venta', 'weight_kg' => 'peso de venta',
            'price_per_kg' => 'precio por kg', 'buyer_name' => 'nombre del comprador', 'buyer_id_number' => 'cédula o RUC',
        ];
    }
}
