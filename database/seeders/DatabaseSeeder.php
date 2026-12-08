<?php

namespace Database\Seeders;

use App\Models\Animal;
use App\Models\Breed;
use App\Models\Feed;
use App\Models\FeedingStage;
use App\Models\Lot;
use App\Models\Medicine;
use App\Models\Parameter;
use App\Models\Role;
use App\Models\User;
use App\Models\Treatment;
use App\Models\Weighing;
use App\Models\Feeding;
use Illuminate\Support\Carbon;
use Illuminate\Database\Seeder;

/**
 * Datos iniciales. Coinciden con el ejemplo del Documento de Análisis (novillo NOV-015).
 *
 * Las fechas son RELATIVAS A HOY: el animal ingresó hace 45 días y su último pesaje
 * es de hoy. Así, el día que se presente el sistema, el Core da los mismos números
 * del documento (GDP 0.81, ración 31.2 kg, ICS 1.95, IEE 85.0, faltan 117 días).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $roles = collect([
            ['admin', 'Administrador', 'Gestiona usuarios, catálogos, animales y parámetros del Core'],
            ['vet', 'Veterinario', 'Registra tratamientos'],
            ['operator', 'Operario', 'Registra pesajes y alimentación'],
        ])->mapWithKeys(fn ($r) => [$r[0] => Role::create(['code' => $r[0], 'name' => $r[1], 'description' => $r[2]])]);

        $admin = User::create(['first_name' => 'Kim', 'last_name' => 'Ramos', 'email' => 'admin@agrogest.com', 'password' => 'Admin2026*', 'role_id' => $roles['admin']->id]);
        $vet = User::create(['first_name' => 'Luis', 'last_name' => 'Vega', 'email' => 'vet@agrogest.com', 'password' => 'Vet2026*', 'role_id' => $roles['vet']->id]);
        $operator = User::create(['first_name' => 'Pedro', 'last_name' => 'Díaz', 'email' => 'operario@agrogest.com', 'password' => 'Op2026*', 'role_id' => $roles['operator']->id]);

        foreach (['Brahman' => 'Cebú, resistente al calor', 'Angus' => 'Carne de alta calidad', 'Charolais' => 'Gran tamaño y rápido crecimiento'] as $n => $d) {
            Breed::create(['name' => $n, 'description' => $d]);
        }

        foreach ([['Levante', 150, 250, 3.0, 0.6, 6.0], ['Engorde', 250, 400, 2.5, 0.9, 8.0], ['Finalización', 400, 800, 2.2, 1.0, 9.0]] as [$n, $a, $b, $c, $g, $f]) {
            FeedingStage::create(['name' => $n, 'min_weight' => $a, 'max_weight' => $b, 'intake_pct' => $c, 'expected_gdp' => $g, 'target_fca' => $f]);
        }

        $silage = Feed::create(['name' => 'Ensilaje de maíz', 'dry_matter_pct' => 30, 'cost_per_kg' => 0.035, 'stock_kg' => 25000]);
        $mix = Feed::create(['name' => 'Balanceado de engorde', 'dry_matter_pct' => 88, 'cost_per_kg' => 0.35, 'stock_kg' => 4000]);

        $l1 = Lot::create(['code' => 'L-01', 'name' => 'Corral norte', 'capacity' => 20, 'feed_id' => $silage->id]);
        $l2 = Lot::create(['code' => 'L-02', 'name' => 'Corral sur', 'capacity' => 20, 'feed_id' => $silage->id]);
        Lot::create(['code' => 'L-03', 'name' => 'Corral de cuarentena', 'capacity' => 2, 'feed_id' => $silage->id]);

        // [nombre, tipo, dosis/kg, dosis máx, intervalo mín, días de retiro, costo/ml, stock]
        foreach ([
            ['Ivermectina 1 %', 'Antiparasitario', 0.1, 50, 30, 28, 0.08, 1250],
            ['Ceftiofur 5 %', 'Antibiótico', 0.02, 20, 1, 4, 1.368, 200],
            ['Oxitetraciclina LA', 'Antibiótico', 0.1, 50, 3, 28, 0.12, 800],
            ['Meloxicam 2 %', 'Antiinflamatorio', 0.025, 15, 3, 15, 0.30, 300],
            ['Complejo B', 'Vitamina', 0.02, 20, 15, 0, 0.05, 500],
        ] as [$n, $t, $d, $m, $i, $w, $c, $st]) {
            Medicine::create(['name' => $n, 'type' => $t, 'dose_per_kg' => $d, 'max_dose' => $m, 'min_interval_days' => $i, 'withdrawal_days' => $w, 'unit_cost' => $c, 'stock' => $st]);
        }

        foreach ([
            ['price_per_kg', '2.30', 'Precio por kg en pie (USD)'],
            ['ics_threshold', '6', 'Umbral del índice de carga sanitaria'],
            ['ics_lambda', '0.05', 'Tasa de decaimiento sanitario (λ)'],
            ['target_margin', '25', 'Margen de ganancia objetivo (%)'],
            ['max_daily_change_kg', '3', 'Cambio máximo de peso por día (kg)'],
        ] as [$k, $v, $d]) {
            Parameter::create(['key' => $k, 'value' => $v, 'description' => $d]);
        }

        // Línea de tiempo relativa a hoy: ingreso = hoy − 45 días.
        $entry = Carbon::today()->subDays(45);
        $day = fn (int $d) => $entry->copy()->addDays($d)->toDateString();

        // [arete, raza, lote, peso de ingreso, [día, peso]...]
        $animals = [
            ['NOV-015', 'Brahman', $l2, 320, [[15, 332], [30, 345], [45, 356]]],  // animal del ejemplo
            ['NOV-011', 'Brahman', $l2, 320, [[15, 334], [30, 348], [45, 362]]],
            ['NOV-012', 'Brahman', $l2, 310, [[15, 323], [30, 336], [45, 349]]],
            ['NOV-022', 'Angus', $l2, 309, [[15, 314], [30, 319], [45, 323]]],    // engorda poco: "Vender ahora"
            ['NOV-008', 'Charolais', $l1, 407, [[15, 422], [30, 437], [45, 452]]], // llegó a 450 kg: "Listo para venta"
            ['NOV-019', 'Brahman', $l1, 375, [[15, 389], [30, 404], [45, 418]]],   // tratado hace 5 días: "Bloqueado por retiro"
        ];
        $created = [];
        foreach ($animals as [$tag, $breed, $lot, $w0, $ws]) {
            $a = Animal::create(['tag_number' => $tag, 'sex' => 'Macho', 'entry_date' => $day(0), 'entry_weight' => $w0,
                'purchase_cost' => $tag === 'NOV-015' ? 560 : round($w0 * 1.75), 'target_weight' => 450,
                'breed_id' => Breed::where('name', $breed)->value('id'), 'lot_id' => $lot->id]);
            foreach ($ws as [$d, $w]) {
                Weighing::create(['animal_id' => $a->id, 'weighed_at' => $day($d), 'weight_kg' => $w, 'user_id' => $operator->id]);
            }
            $created[$tag] = $a;
        }

        // Alimento entregado cada 15 días (kg de ensilaje). Con estas cantidades,
        // al NOV-015 le corresponden 382.5 kg de materia seca, como en el documento.
        foreach ([[$l2, [1650, 1660, 1677.90]], [$l1, [1355, 1353, 883]]] as [$lot, $qs]) {
            foreach ($qs as $i => $q) {
                Feeding::create(['lot_id' => $lot->id, 'feed_id' => $silage->id, 'quantity_kg' => $q, 'fed_at' => $day(15 * ($i + 1)), 'user_id' => $operator->id]);
            }
        }

        // Tratamientos: [arete, medicamento, día, diagnóstico]
        $core = app(\App\Services\PerformanceService::class);
        foreach ([
            ['NOV-015', 'Ivermectina 1 %', 5, 'Desparasitación de ingreso'],
            ['NOV-015', 'Ceftiofur 5 %', 35, 'Neumonía leve'],
            ['NOV-019', 'Oxitetraciclina LA', 40, 'Pododermatitis'],
            // NOV-012 recibió varios medicamentos seguidos: su ICS supera 6 → "En revisión".
            ['NOV-012', 'Ceftiofur 5 %', 39, 'Neumonía'],
            ['NOV-012', 'Meloxicam 2 %', 43, 'Fiebre e inflamación'],
            ['NOV-012', 'Oxitetraciclina LA', 43, 'Neumonía recurrente'],
        ] as [$tag, $med, $d, $diag]) {
            $a = $created[$tag]->fresh('weighings');
            $m = Medicine::where('name', $med)->first();
            $applied = Carbon::parse($day($d));
            $dose = $core->dose($core->weightAt($a, $applied), $m);
            Treatment::create(['animal_id' => $a->id, 'medicine_id' => $m->id, 'user_id' => $vet->id, 'diagnosis' => $diag,
                'applied_at' => $applied, 'dose_applied' => round($dose, 2), 'cost' => round($dose * $m->unit_cost, 2),
                'withdrawal_until' => $core->withdrawalUntil($applied, $m)]);
        }

        // Venta histórica: NOV-001 ingresó hace 130 días y se vendió hace 10 días.
        $sold = Animal::create(['tag_number' => 'NOV-001', 'sex' => 'Macho', 'entry_date' => Carbon::today()->subDays(130)->toDateString(),
            'entry_weight' => 380, 'purchase_cost' => 665, 'target_weight' => 460, 'status' => Animal::STATUS_SOLD,
            'breed_id' => Breed::where('name', 'Charolais')->value('id'), 'lot_id' => $l1->id]);
        foreach ([[100, 412], [70, 436], [40, 452], [10, 465]] as [$ago, $w]) {
            Weighing::create(['animal_id' => $sold->id, 'weighed_at' => Carbon::today()->subDays($ago)->toDateString(), 'weight_kg' => $w, 'user_id' => $operator->id]);
        }
        \App\Models\Sale::create(['code' => 'VTA-0001', 'buyer_name' => 'Camal Municipal de Quito', 'buyer_id_number' => '1790900002001',
            'weight_kg' => 465, 'price_per_kg' => 2.30, 'total' => round(465 * 2.30, 2), 'sold_at' => Carbon::today()->subDays(10)->toDateString(),
            'animal_id' => $sold->id, 'user_id' => $admin->id]);

        // La tarea diaria del Core actualiza los estados (por ejemplo, NOV-008 pasa a "Listo para venta").
        \Illuminate\Support\Facades\Artisan::call('core:actualizar');
    }
}
