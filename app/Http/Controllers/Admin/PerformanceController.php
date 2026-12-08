<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Animal;
use App\Models\Lot;
use App\Models\Parameter;
use App\Services\PerformanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Panel de rendimiento (Core): IEE y recomendación de venta de cada animal.
 */
class PerformanceController extends Controller
{
    public function index(Request $request, PerformanceService $core, bool $reviewOnly = false)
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

        $listed = $reviewOnly
            // Animales marcados para revisión veterinaria: ICS sobre el umbral.
            ? $rows->filter(fn ($r) => $r['ics'] > $threshold)->sortByDesc('ics')->values()
            : $rows;

        return view('core.performance', [
            'rows' => $listed,
            'lots' => Lot::orderBy('code')->get(),
            'from' => $from,
            'to' => $to,
            'reviewOnly' => $reviewOnly,
            'threshold' => $threshold,
            'lastRun' => Cache::get('core_last_run'),
            'kpis' => [
                ['Animales en engorde', $rows->count(), ''],
                ['IEE promedio', $scores->count() ? number_format($scores->avg(), 1) : '—', '/ 100'],
                ['GDP promedio', $gdps->count() ? number_format($gdps->avg(), 2) : '—', 'kg/día'],
                ['Listos para venta', $rows->where('recommendation.code', 'ready')->count(), ''],
                ['En revisión (ICS > '.rtrim(rtrim(number_format($threshold, 1), '0'), '.').')', $rows->filter(fn ($r) => $r['ics'] > $threshold)->count(), ''],
            ],
        ]);
    }

    /** Animales marcados para revisión (ICS mayor al umbral). */
    public function review(Request $request, PerformanceService $core)
    {
        return $this->index($request, $core, true);
    }

    /** Ejecuta ahora la tarea programada diaria (core:actualizar). */
    public function run()
    {
        Artisan::call('core:actualizar');

        return back()->with('ok', 'Tarea diaria ejecutada. '.trim(collect(explode("\n", Artisan::output()))->filter()->last()));
    }
}
