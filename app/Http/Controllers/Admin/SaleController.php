<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaleRequest;
use App\Models\Animal;
use App\Models\Lot;
use App\Models\Parameter;
use App\Models\Sale;
use App\Models\Weighing;
use App\Services\PerformanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ventas (Core): registra la venta de un animal. Se bloquea si tiene retiro activo.
 */
class SaleController extends Controller
{
    public function __construct(private PerformanceService $core) {}

    public function index()
    {
        $sales = Sale::with(['animal.breed', 'animal.lot', 'user'])->orderByDesc('sold_at')->orderByDesc('id')->paginate(15);
        $all = Sale::all();

        return view('core.sales.index', [
            'items' => $sales,
            'totals' => [
                ['Animales vendidos', $all->count(), ''],
                ['Kilos vendidos', number_format($all->sum('weight_kg'), 0), 'kg'],
                ['Ingresos', '$'.number_format($all->sum('total'), 2), ''],
                ['Precio promedio', $all->sum('weight_kg') > 0 ? '$'.number_format($all->sum('total') / $all->sum('weight_kg'), 2) : '—', '/ kg'],
            ],
        ]);
    }

    public function create()
    {
        return view('core.sales.form', [
            'lots' => Lot::orderBy('code')->get(),
            'price' => (float) Parameter::get('price_per_kg', 2.30),
        ]);
    }

    public function store(SaleRequest $request)
    {
        $data = $request->validated();
        $animal = Animal::findOrFail($data['animal_id']);
        $soldAt = Carbon::parse($data['sold_at']);

        $sale = DB::transaction(function () use ($data, $animal, $soldAt, $request) {
            $sale = Sale::create([
                'code' => 'VTA-'.str_pad((string) ((int) Sale::max('id') + 1), 4, '0', STR_PAD_LEFT),
                'buyer_name' => $data['buyer_name'],
                'buyer_id_number' => $data['buyer_id_number'],
                'weight_kg' => $data['weight_kg'],
                'price_per_kg' => $data['price_per_kg'],
                'total' => round($data['weight_kg'] * $data['price_per_kg'], 2), // lo calcula el servidor
                'sold_at' => $soldAt,
                'animal_id' => $animal->id,
                'user_id' => $request->user()->id,
            ]);

            // El peso de venta queda registrado como último pesaje del animal.
            if (! $animal->weighings()->where('weighed_at', $soldAt->toDateString())->exists()) {
                Weighing::create(['animal_id' => $animal->id, 'weighed_at' => $soldAt, 'weight_kg' => $data['weight_kg'], 'user_id' => $request->user()->id]);
            }
            $animal->update(['status' => Animal::STATUS_SOLD]);

            return $sale;
        });

        return redirect()->route('sales.index')->with('ok', sprintf(
            'Venta %s registrada: %s, %.1f kg × $%.2f = $%s.',
            $sale->code, $animal->tag_number, $sale->weight_kg, $sale->price_per_kg, number_format($sale->total, 2)
        ));
    }

    /** Anular una venta: el animal vuelve a estar en engorde. */
    public function destroy(Sale $sale)
    {
        DB::transaction(function () use ($sale) {
            $sale->animal->update(['status' => Animal::STATUS_FATTENING]);
            $sale->delete();
        });

        return redirect()->route('sales.index')->with('ok', 'Venta anulada. El animal volvió a "En engorde".');
    }

    /**
     * Vista previa para el formulario (Vue 3): peso, recomendación del Core y
     * bloqueo por retiro antes de guardar. GET /admin/sales/preview
     */
    public function preview(Request $request)
    {
        $animal = Animal::with(['weighings', 'treatments.medicine', 'lot.feed'])->find($request->query('animal_id'));
        if (! $animal) {
            return response()->json(['ready' => false]);
        }
        $date = strtotime((string) $request->query('sold_at')) ? Carbon::parse($request->query('sold_at')) : now();
        $s = $this->core->summary($animal, $date);
        $w = $this->core->activeWithdrawal($animal, $date);
        $costs = $s['costs'];

        return response()->json([
            'ready' => true,
            'weight' => round($s['weight'], 1),
            'target' => $animal->target_weight,
            'recommendation' => $s['recommendation']['label'],
            'detail' => $s['recommendation']['detail'],
            'iee' => $s['iee'] ? round($s['iee']['score'], 1) : null,
            'class' => $s['iee']['class'] ?? 'No disponible',
            'cost_total' => round($costs['total'], 2),
            'blocked' => (bool) $w,
            'blocked_msg' => $w ? sprintf('Tiene retiro de %s hasta el %s.', $w->medicine->name, $w->withdrawal_until->format('d/m/Y')) : null,
        ]);
    }
}
