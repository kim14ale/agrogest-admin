<?php

namespace App\Services;

use App\Models\Animal;
use App\Models\Feeding;
use App\Models\FeedingStage;
use App\Models\Medicine;
use App\Models\Parameter;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * MOTOR DE RENDIMIENTO DEL ENGORDE (Core de AgroGest).
 *
 * Implementa los cinco cálculos encadenados del Documento de Análisis:
 *   1. Ganancia diaria de peso (GDP) por regresión lineal.
 *   2. Ración ajustada según el rendimiento.
 *   3. Dosis exacta, período de retiro e Índice de Carga Sanitaria (ICS).
 *   4. Índice de Eficiencia del Engorde (IEE), de 0 a 100.
 *   5. Punto óptimo de venta (análisis marginal).
 *
 * Todos los cálculos aceptan una fecha de corte ($asOf): el Core evalúa al
 * animal "como estaba" en esa fecha. Por defecto es hoy.
 */
class PerformanceService
{
    /** Ventana de pesajes para la regresión (días). */
    public const GDP_WINDOW_DAYS = 60;

    // ------------------------------------------------------------------
    // Datos base
    // ------------------------------------------------------------------

    private function asOf(?CarbonInterface $asOf): Carbon
    {
        return Carbon::parse($asOf ?? now())->startOfDay();
    }

    private function param(string $key, float $default): float
    {
        return (float) Parameter::get($key, $default);
    }

    /** Peso del animal a la fecha de corte (último pesaje o peso de ingreso). */
    public function weightAt(Animal $animal, ?CarbonInterface $asOf = null): float
    {
        $date = $this->asOf($asOf);
        $last = $animal->weighings->filter(fn ($w) => $w->weighed_at->lte($date))->sortBy('weighed_at')->last();

        return $last ? (float) $last->weight_kg : $animal->entry_weight;
    }

    // ------------------------------------------------------------------
    // 1. Ganancia diaria de peso (regresión lineal por mínimos cuadrados)
    // ------------------------------------------------------------------

    /**
     * GDP = [n·Σ(d·p) − Σd·Σp] ÷ [n·Σd² − (Σd)²]
     * d = días desde el ingreso, p = peso. Se usan los pesajes de los últimos
     * 60 días (y el peso de ingreso si cae dentro de esa ventana).
     */
    public function calculateGdp(Animal $animal, ?CarbonInterface $asOf = null): ?float
    {
        $date = $this->asOf($asOf);
        $from = $date->copy()->subDays(self::GDP_WINDOW_DAYS);

        $points = [];
        if ($animal->entry_date->gte($from)) {
            $points[] = [0, $animal->entry_weight];
        }
        foreach ($animal->weighings as $w) {
            if ($w->weighed_at->between($from, $date)) {
                $points[] = [$animal->entry_date->diffInDays($w->weighed_at), (float) $w->weight_kg];
            }
        }

        $n = count($points);
        if ($n < 2) {
            return null;
        }

        $sd = $sp = $sdd = $sdp = 0;
        foreach ($points as [$d, $p]) {
            $sd += $d;
            $sp += $p;
            $sdd += $d * $d;
            $sdp += $d * $p;
        }
        $den = $n * $sdd - $sd * $sd;

        return $den == 0 ? null : ($n * $sdp - $sd * $sp) / $den;
    }

    /**
     * Datos para la gráfica de la ficha: todos los pesajes y la recta de la
     * regresión (peso = intercepto + GDP × día) calculada con la misma ventana.
     */
    public function regression(Animal $animal, ?CarbonInterface $asOf = null): array
    {
        $date = $this->asOf($asOf);
        $from = $date->copy()->subDays(self::GDP_WINDOW_DAYS);
        $all = [[0, $animal->entry_weight, $animal->entry_date->gte($from)]];
        foreach ($animal->weighings as $w) {
            if ($w->weighed_at->lte($date)) {
                $all[] = [$animal->entry_date->diffInDays($w->weighed_at), (float) $w->weight_kg, $w->weighed_at->gte($from)];
            }
        }
        $used = array_values(array_filter($all, fn ($p) => $p[2]));
        $gdp = $this->calculateGdp($animal, $asOf);
        $intercept = null;
        if ($gdp !== null && count($used) > 0) {
            $intercept = array_sum(array_column($used, 1)) / count($used) - $gdp * array_sum(array_column($used, 0)) / count($used);
        }

        return ['points' => $all, 'gdp' => $gdp, 'intercept' => $intercept];
    }

    // ------------------------------------------------------------------
    // 2. Etapa y ración ajustada
    // ------------------------------------------------------------------

    public function stage(Animal $animal, ?CarbonInterface $asOf = null): ?FeedingStage
    {
        return FeedingStage::forWeight($this->weightAt($animal, $asOf));
    }

    /**
     * Factor de ajuste = 1 + 0.5 × (1 − GDP ÷ GDP esperada), limitado entre 0.90 y 1.15.
     * Si el animal engorda menos de lo esperado, come un poco más; si engorda más, un poco menos.
     */
    public function adjustmentFactor(?float $gdp, ?FeedingStage $stage): float
    {
        if ($gdp === null || ! $stage || $stage->expected_gdp <= 0) {
            return 1.0;
        }

        return max(0.90, min(1.15, 1 + 0.5 * (1 - $gdp / $stage->expected_gdp)));
    }

    /**
     * Ración MS = Peso × %Consumo de la etapa × Factor de ajuste
     * Ración en alimento = Ración MS ÷ %Materia seca del alimento del lote
     */
    public function ration(Animal $animal, ?CarbonInterface $asOf = null): ?array
    {
        $stage = $this->stage($animal, $asOf);
        if (! $stage) {
            return null;
        }

        $weight = $this->weightAt($animal, $asOf);
        $gdp = $this->calculateGdp($animal, $asOf);
        $factor = $this->adjustmentFactor($gdp, $stage);
        $dryMatter = $weight * ($stage->intake_pct / 100) * $factor;

        $feed = $animal->lot->feed;
        $feedKg = $dryMatter / ($feed->dry_matter_pct / 100);

        return [
            'stage' => $stage,
            'factor' => $factor,
            'dry_matter_kg' => $dryMatter,
            'feed' => $feed,
            'feed_kg' => $feedKg,
            'daily_cost' => $feedKg * $feed->cost_per_kg,
        ];
    }

    // ------------------------------------------------------------------
    // 3. Dosis exacta, período de retiro e Índice de Carga Sanitaria
    // ------------------------------------------------------------------

    /** Dosis = mínimo(Peso × Dosis por kg ; Dosis máxima) */
    public function dose(float $weight, Medicine $medicine): float
    {
        return min($weight * $medicine->dose_per_kg, $medicine->max_dose);
    }

    /** Fin del retiro = Fecha de aplicación + Días de retiro */
    public function withdrawalUntil(CarbonInterface $appliedAt, Medicine $medicine): Carbon
    {
        return Carbon::parse($appliedAt)->startOfDay()->addDays($medicine->withdrawal_days);
    }

    /**
     * ICS = Σ wᵢ · e^(−λ · tᵢ)
     * wᵢ = peso del tipo de medicamento, tᵢ = días desde la aplicación, λ = tasa de decaimiento.
     * $extra permite simular un tratamiento nuevo antes de guardarlo.
     */
    public function ics(Animal $animal, ?CarbonInterface $asOf = null, array $extra = []): float
    {
        $date = $this->asOf($asOf);
        $lambda = $this->param('ics_lambda', 0.05);

        $items = $animal->treatments
            ->filter(fn ($t) => $t->applied_at->lte($date))
            ->map(fn ($t) => [$t->medicine->healthWeight(), $t->applied_at])
            ->all();

        foreach ($extra as [$weight, $appliedAt]) {
            $items[] = [$weight, Carbon::parse($appliedAt)];
        }

        $sum = 0;
        foreach ($items as [$w, $applied]) {
            $t = max(0, $applied->diffInDays($date, false));
            $sum += $w * exp(-$lambda * $t);
        }

        return $sum;
    }

    /** Tratamiento con retiro vigente a la fecha de corte (bloquea la venta). */
    public function activeWithdrawal(Animal $animal, ?CarbonInterface $asOf = null)
    {
        $date = $this->asOf($asOf);

        return $animal->treatments
            ->filter(fn ($t) => $t->applied_at->lte($date) && $t->withdrawal_until->gt($date))
            ->sortByDesc('withdrawal_until')
            ->first();
    }

    // ------------------------------------------------------------------
    // 4. Conversión alimenticia, costos e Índice de Eficiencia del Engorde
    // ------------------------------------------------------------------

    /**
     * Consumo asignado = Alimento entregado × %MS × (Peso del animal ÷ Σ Pesos del lote)
     * Se suman las entregas al lote desde que el animal ingresó.
     *
     * @return array{dry_matter_kg: float, cost: float}
     */
    public function assignedFeed(Animal $animal, ?CarbonInterface $asOf = null): array
    {
        $date = $this->asOf($asOf);
        $lot = $animal->lot;
        $lotAnimals = $lot->animals()->with(['weighings', 'sale'])->get();

        $feedings = Feeding::with('feed')
            ->where('lot_id', $lot->id)
            ->where('fed_at', '>=', $animal->entry_date->toDateString())
            ->where('fed_at', '<=', $date->toDateString())
            ->get();

        $dryMatter = $cost = 0;
        foreach ($feedings as $f) {
            // Animales que estaban en el corral ese día y su peso en esa fecha.
            // (un animal vendido cuenta hasta el día de su venta; uno dado de baja no cuenta)
            $present = $lotAnimals->filter(fn ($a) => $a->entry_date->lte($f->fed_at)
                && $a->status !== Animal::STATUS_DOWN
                && (! $a->sale || $a->sale->sold_at->gte($f->fed_at)));
            $total = $present->sum(fn ($a) => $this->weightAt($a, $f->fed_at));
            if ($total <= 0) {
                continue;
            }
            $share = $this->weightAt($animal, $f->fed_at) / $total;
            $dryMatter += $f->quantity_kg * ($f->feed->dry_matter_pct / 100) * $share;
            $cost += $f->quantity_kg * $f->feed->cost_per_kg * $share;
        }

        return ['dry_matter_kg' => $dryMatter, 'cost' => $cost];
    }

    /** CA = Σ Consumo asignado (kg MS) ÷ (Peso actual − Peso de ingreso) */
    public function fca(Animal $animal, ?CarbonInterface $asOf = null): ?float
    {
        $gain = $this->weightAt($animal, $asOf) - $animal->entry_weight;
        $dm = $this->assignedFeed($animal, $asOf)['dry_matter_kg'];

        return ($gain > 0 && $dm > 0) ? $dm / $gain : null;
    }

    /** Costo total = compra + alimento asignado + medicamentos. */
    public function costs(Animal $animal, ?CarbonInterface $asOf = null): array
    {
        $date = $this->asOf($asOf);
        $feed = $this->assignedFeed($animal, $asOf)['cost'];
        $medicines = $animal->treatments->filter(fn ($t) => $t->applied_at->lte($date))->sum('cost');
        $total = $animal->purchase_cost + $feed + $medicines;
        $value = $this->weightAt($animal, $asOf) * $this->param('price_per_kg', 2.30);

        return [
            'purchase' => $animal->purchase_cost,
            'feed' => $feed,
            'medicines' => $medicines,
            'total' => $total,
            'value' => $value,
            'margin' => $value - $total,
        ];
    }

    /**
     * IEE = 100 × (0.35·C + 0.30·A + 0.20·S + 0.15·E)
     *   C = GDP ÷ GDP esperada            A = CA objetivo ÷ CA real
     *   S = 1 − ICS ÷ 10                  E = (Margen ÷ Costo total) ÷ Margen objetivo
     * Cada componente se limita entre 0 y 1.
     */
    public function iee(Animal $animal, ?CarbonInterface $asOf = null): ?array
    {
        $gdp = $this->calculateGdp($animal, $asOf);
        $stage = $this->stage($animal, $asOf);
        $fca = $this->fca($animal, $asOf);
        if ($gdp === null || ! $stage || $fca === null) {
            return null; // No disponible: faltan pesajes o registros de alimentación.
        }

        $clamp = fn ($v) => max(0, min(1, $v));
        $costs = $this->costs($animal, $asOf);
        $targetMargin = $this->param('target_margin', 25) / 100;

        $c = $clamp($gdp / $stage->expected_gdp);
        $a = $clamp($stage->target_fca / $fca);
        $s = $clamp(1 - $this->ics($animal, $asOf) / 10);
        $e = $costs['total'] > 0 ? $clamp(($costs['margin'] / $costs['total']) / $targetMargin) : 0;

        $score = 100 * (0.35 * $c + 0.30 * $a + 0.20 * $s + 0.15 * $e);

        return [
            'score' => $score,
            'class' => $this->classify($score),
            'components' => ['C' => $c, 'A' => $a, 'S' => $s, 'E' => $e],
            'fca' => $fca,
        ];
    }

    public function classify(?float $score): string
    {
        return match (true) {
            $score === null => 'No disponible',
            $score >= 80 => 'Eficiente',
            $score >= 60 => 'Normal',
            default => 'Bajo rendimiento',
        };
    }

    // ------------------------------------------------------------------
    // 5. Punto óptimo de venta
    // ------------------------------------------------------------------

    /**
     * Ingreso diario = GDP × Precio en pie
     * Costo diario   = Ración en alimento × Costo por kg del alimento
     * Días para el peso objetivo = (Peso objetivo − Peso actual) ÷ GDP
     *
     * Orden de la recomendación: retiro → vender ahora → listo → continuar.
     */
    public function recommendation(Animal $animal, ?CarbonInterface $asOf = null): array
    {
        $gdp = $this->calculateGdp($animal, $asOf);
        $weight = $this->weightAt($animal, $asOf);
        $ration = $this->ration($animal, $asOf);
        $income = $gdp !== null ? $gdp * $this->param('price_per_kg', 2.30) : null;
        $cost = $ration['daily_cost'] ?? null;
        $days = ($gdp !== null && $gdp > 0 && $weight < $animal->target_weight)
            ? (int) ceil(($animal->target_weight - $weight) / $gdp) : null;

        $base = ['income' => $income, 'cost' => $cost, 'days_to_target' => $days];

        if (in_array($animal->status, [Animal::STATUS_SOLD, Animal::STATUS_DOWN])) {
            return $base + ['code' => 'closed', 'label' => $animal->status, 'detail' => 'El animal ya no está en engorde.'];
        }
        if ($w = $this->activeWithdrawal($animal, $asOf)) {
            return $base + ['code' => 'blocked', 'label' => 'Bloqueado por retiro',
                'detail' => 'Tiene retiro de '.$w->medicine->name.' hasta el '.$w->withdrawal_until->format('d/m/Y').'.'];
        }
        if ($income === null || $cost === null) {
            return $base + ['code' => 'na', 'label' => 'No disponible', 'detail' => 'Faltan pesajes para calcular la GDP.'];
        }
        if ($cost >= $income) {
            return $base + ['code' => 'sell', 'label' => 'Vender ahora',
                'detail' => sprintf('El costo diario ($%.2f) ya supera al ingreso diario ($%.2f).', $cost, $income)];
        }
        if ($weight >= $animal->target_weight) {
            return $base + ['code' => 'ready', 'label' => 'Listo para venta', 'detail' => 'Alcanzó el peso objetivo.'];
        }

        return $base + ['code' => 'continue', 'label' => 'Continuar engorde',
            'detail' => sprintf('Ingreso diario $%.2f > costo diario $%.2f. Faltan %d días para %s kg.', $income, $cost, $days, number_format($animal->target_weight, 0))];
    }

    /** Resumen completo de un animal (lo usan el panel y la ficha). */
    public function summary(Animal $animal, ?CarbonInterface $asOf = null): array
    {
        return [
            'animal' => $animal,
            'weight' => $this->weightAt($animal, $asOf),
            'gdp' => $this->calculateGdp($animal, $asOf),
            'ration' => $this->ration($animal, $asOf),
            'ics' => $this->ics($animal, $asOf),
            'iee' => $this->iee($animal, $asOf),
            'costs' => $this->costs($animal, $asOf),
            'recommendation' => $this->recommendation($animal, $asOf),
        ];
    }
}
