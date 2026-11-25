<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TreatmentRequest;
use App\Models\Animal;
use App\Models\Lot;
use App\Models\Medicine;
use App\Models\Parameter;
use App\Models\Treatment;
use App\Services\PerformanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tratamientos (Core): dosis exacta según el peso, período de retiro e ICS.
 */
class TreatmentController extends Controller
{
    public function __construct(private PerformanceService $core) {}

    public function index()
    {
        return view('core.treatments.index', [
            'items' => Treatment::with(['animal.lot', 'medicine', 'user'])->orderByDesc('applied_at')->orderByDesc('id')->paginate(15),
        ]);
    }

    public function create()
    {
        return view('core.treatments.form', [
            'lots' => Lot::orderBy('code')->get(),
            'medicines' => Medicine::orderBy('name')->get(),
        ]);
    }

    public function store(TreatmentRequest $request)
    {
        $animal = Animal::with(['weighings', 'treatments.medicine'])->findOrFail($request->input('animal_id'));
        $medicine = Medicine::findOrFail($request->input('medicine_id'));
        $applied = Carbon::parse($request->input('applied_at'));

        // El servidor calcula la dosis, el costo y el fin del retiro: el usuario no los escribe.
        $dose = $this->core->dose($this->core->weightAt($animal, $applied), $medicine);

        DB::transaction(function () use ($request, $animal, $medicine, $applied, $dose) {
            Treatment::create([
                'animal_id' => $animal->id,
                'medicine_id' => $medicine->id,
                'user_id' => $request->user()->id,
                'diagnosis' => $request->input('diagnosis'),
                'applied_at' => $applied,
                'dose_applied' => round($dose, 2),
                'cost' => round($dose * $medicine->unit_cost, 2),
                'withdrawal_until' => $this->core->withdrawalUntil($applied, $medicine),
            ]);
            $medicine->decrement('stock', round($dose, 2));
        });

        return redirect()->route('animals.show', $animal)->with('ok', sprintf(
            'Tratamiento registrado: %.2f ml de %s. No se puede vender hasta el %s.',
            $dose, $medicine->name, $this->core->withdrawalUntil($applied, $medicine)->format('d/m/Y')
        ));
    }

    public function destroy(Treatment $treatment)
    {
        DB::transaction(function () use ($treatment) {
            $treatment->medicine->increment('stock', $treatment->dose_applied);
            $treatment->delete();
        });

        return back()->with('ok', 'Tratamiento eliminado y stock devuelto.');
    }

    /**
     * Vista previa para el formulario (Vue 3): dosis, retiro, intervalo e ICS
     * antes de guardar. GET /admin/treatments/preview
     */
    public function preview(Request $request)
    {
        $animal = Animal::with(['weighings', 'treatments.medicine'])->find($request->query('animal_id'));
        $medicine = Medicine::find($request->query('medicine_id'));
        if (! $animal || ! $medicine) {
            return response()->json(['ready' => false]);
        }

        $applied = strtotime((string) $request->query('applied_at')) ? Carbon::parse($request->query('applied_at')) : now();
        $weight = $this->core->weightAt($animal, $applied);
        $dose = $this->core->dose($weight, $medicine);
        $last = $animal->treatments->where('medicine_id', $medicine->id)->filter(fn ($t) => $t->applied_at->lte($applied))->sortBy('applied_at')->last();
        $daysSince = $last ? (int) $last->applied_at->diffInDays($applied) : null;
        $icsNow = $this->core->ics($animal, $applied);
        $icsNew = $this->core->ics($animal, $applied, [[$medicine->healthWeight(), $applied]]);
        $threshold = (float) Parameter::get('ics_threshold', 6);

        return response()->json([
            'ready' => true,
            'weight' => round($weight, 1),
            'dose_per_kg' => $medicine->dose_per_kg,
            'dose' => round($dose, 2),
            'capped' => $weight * $medicine->dose_per_kg > $medicine->max_dose,
            'max_dose' => $medicine->max_dose,
            'withdrawal_days' => $medicine->withdrawal_days,
            'withdrawal_until' => $this->core->withdrawalUntil($applied, $medicine)->format('d/m/Y'),
            'cost' => round($dose * $medicine->unit_cost, 2),
            'interval_ok' => $daysSince === null || $daysSince >= $medicine->min_interval_days,
            'days_since' => $daysSince,
            'min_interval' => $medicine->min_interval_days,
            'stock_ok' => $medicine->stock >= $dose,
            'stock' => $medicine->stock,
            'ics_now' => round($icsNow, 2),
            'ics_new' => round($icsNew, 2),
            'threshold' => $threshold,
            'ics_high' => $icsNew > $threshold,
        ]);
    }
}
