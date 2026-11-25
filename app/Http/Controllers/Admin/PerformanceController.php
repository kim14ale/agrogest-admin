<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Animal;
use App\Models\Lot;
use App\Models\Parameter;
use App\Services\PerformanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Panel de rendimiento (Core): IEE y recomendación de venta de cada animal.
 */
class PerformanceController extends Controller
{
    public function __invoke(Request $request, PerformanceService $core)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'before_or_equal:today'],
            'lot_id' => ['nullable', 'integer', 'exists:lots,id'],
        ], [], ['from' => 'fecha de inicio', 'to' => 'fecha de fin', 'lot_id' => 'lote']);

        $from = Carbon::parse($data['from'] ?? now()->subMonths(6))->startOfDay();
        $to = Carbon::parse($data['to'] ?? now())->startOfDay(); // fecha de corte del Core

        $animals = Animal::with(['breed', 'lot.feed', 'weighings', 'treatments.medicine'])
            ->whereIn('status', [Animal::STATUS_FATTENING, Animal::STATUS_READY])
            ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])
            ->when($data['lot_id'] ?? null, fn ($q, $lot) => $q->where('lot_id', $lot))
            ->get();

        $rows = $animals->map(fn ($a) => $core->summary($a, $to))
            ->sortByDesc(fn ($r) => $r['iee']['score'] ?? -1)
            ->values();

        $threshold = (float) Parameter::get('ics_threshold', 6);
        $scores = $rows->pluck('iee.score')->filter(fn ($v) => $v !== null);
        $gdps = $rows->pluck('gdp')->filter(fn ($v) => $v !== null);

        return view('core.performance', [
            'rows' => $rows,
            'lots' => Lot::orderBy('code')->get(),
            'from' => $from,
            'to' => $to,
            'kpis' => [
                ['Animales en engorde', $rows->count(), ''],
                ['IEE promedio', $scores->count() ? number_format($scores->avg(), 1) : '—', '/ 100'],
                ['GDP promedio', $gdps->count() ? number_format($gdps->avg(), 2) : '—', 'kg/día'],
                ['Listos para venta', $rows->where('recommendation.code', 'ready')->count(), ''],
                ['En revisión (ICS > '.rtrim(rtrim(number_format($threshold, 1), '0'), '.').')', $rows->filter(fn ($r) => $r['ics'] > $threshold)->count(), ''],
            ],
        ]);
    }
}
