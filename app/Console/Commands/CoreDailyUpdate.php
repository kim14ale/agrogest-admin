<?php

namespace App\Console\Commands;

use App\Models\Animal;
use App\Models\Parameter;
use App\Services\PerformanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * TAREA PROGRAMADA DIARIA DEL CORE (se ejecuta sola cada día a las 00:05).
 *  - Recalcula el ICS, el IEE y la recomendación de cada animal en engorde.
 *  - Libera a los animales que terminaron su período de retiro.
 *  - Actualiza el estado: "Listo para venta" si alcanzó el peso objetivo y no
 *    tiene retiro; "En engorde" en otro caso.
 *  - Informa cuántos animales quedan marcados para revisión veterinaria.
 *
 * Manual: php artisan core:actualizar
 */
class CoreDailyUpdate extends Command
{
    protected $signature = 'core:actualizar';

    protected $description = 'Tarea diaria del Core: ICS, retiros, estados y recomendaciones de venta';

    public function handle(PerformanceService $core): int
    {
        $threshold = (float) Parameter::get('ics_threshold', 6);
        $animals = Animal::with(['weighings', 'treatments.medicine', 'lot.feed'])
            ->whereIn('status', [Animal::STATUS_FATTENING, Animal::STATUS_READY])->get();

        $released = $toReady = $toFattening = $review = 0;
        $counts = [];
        $rows = [];

        foreach ($animals as $a) {
            $s = $core->summary($a);
            $withdrawal = $core->activeWithdrawal($a);

            // Retiro que terminó ayer u hoy: el animal queda liberado.
            if ($a->treatments->contains(fn ($t) => $t->withdrawal_until->isToday() || $t->withdrawal_until->isYesterday()) && ! $withdrawal) {
                $released++;
            }

            $newStatus = (! $withdrawal && $s['weight'] >= $a->target_weight) ? Animal::STATUS_READY : Animal::STATUS_FATTENING;
            if ($newStatus !== $a->status) {
                $newStatus === Animal::STATUS_READY ? $toReady++ : $toFattening++;
                $a->update(['status' => $newStatus]);
            }

            if ($s['ics'] > $threshold) {
                $review++;
            }
            $label = $s['recommendation']['label'];
            $counts[$label] = ($counts[$label] ?? 0) + 1;
            $rows[] = [$a->tag_number, number_format($s['ics'], 2), $s['iee'] ? number_format($s['iee']['score'], 1) : '—', $label];
        }

        $this->table(['Arete', 'ICS', 'IEE', 'Recomendación'], $rows);

        $summary = sprintf(
            'Animales evaluados: %d · liberados del retiro: %d · pasaron a "Listo para venta": %d · volvieron a "En engorde": %d · en revisión (ICS > %s): %d.',
            $animals->count(), $released, $toReady, $toFattening, $threshold, $review
        );
        Cache::forever('core_last_run', now()->format('d/m/Y H:i'));
        Log::info('[Core] '.$summary, $counts);
        $this->info($summary);

        return self::SUCCESS;
    }
}
