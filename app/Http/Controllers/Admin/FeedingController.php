<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\FeedingRequest;
use App\Models\Feed;
use App\Models\Feeding;
use App\Models\Lot;
use App\Services\PerformanceService;
use Illuminate\Support\Facades\DB;

/**
 * Alimentación por lote (Core): ración diaria recomendada y registro del alimento entregado.
 */
class FeedingController extends Controller
{
    public function index(PerformanceService $core)
    {
        // Ración diaria recomendada por lote = suma de las raciones ajustadas de sus animales.
        $rations = Lot::with(['feed', 'activeAnimals.weighings', 'activeAnimals.lot.feed'])->orderBy('code')->get()
            ->map(function (Lot $lot) use ($core) {
                $items = $lot->activeAnimals->map(fn ($a) => $core->ration($a))->filter();

                return [
                    'lot' => $lot,
                    'animals' => $lot->activeAnimals->count(),
                    'dry_matter_kg' => $items->sum('dry_matter_kg'),
                    'feed_kg' => $items->sum('feed_kg'),
                    'daily_cost' => $items->sum('daily_cost'),
                ];
            });

        return view('core.feedings.index', [
            'rations' => $rations,
            'items' => Feeding::with(['lot', 'feed', 'user'])->orderByDesc('fed_at')->orderByDesc('id')->paginate(15),
        ]);
    }

    public function create()
    {
        return view('core.feedings.form', [
            'lots' => Lot::with('feed')->orderBy('code')->get(),
            'feeds' => Feed::orderBy('name')->get(),
        ]);
    }

    public function store(FeedingRequest $request)
    {
        DB::transaction(function () use ($request) {
            $feeding = Feeding::create($request->validated() + ['user_id' => $request->user()->id]);
            $feeding->feed->decrement('stock_kg', $feeding->quantity_kg);
        });

        return redirect()->route('feedings.index')->with('ok', 'Alimentación registrada. Se descontó del stock y el Core recalculó la conversión alimenticia.');
    }

    public function destroy(Feeding $feeding)
    {
        DB::transaction(function () use ($feeding) {
            $feeding->feed->increment('stock_kg', $feeding->quantity_kg);
            $feeding->delete();
        });

        return redirect()->route('feedings.index')->with('ok', 'Registro eliminado y stock devuelto.');
    }
}
