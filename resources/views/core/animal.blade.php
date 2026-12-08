@extends('layouts.app')
@section('title', 'Ficha del animal '.$animal->tag_number)
@section('content')
    @php($rec = $s['recommendation'])
    @php($iee = $s['iee'])
    <div class="row g-3 mb-4">
        @foreach ([
            ['Peso actual', number_format($s['weight'], 1), 'kg'],
            ['GDP (regresión lineal)', $s['gdp'] !== null ? number_format($s['gdp'], 2) : '—', 'kg/día'],
            ['Ración diaria'.($s['ration'] ? ' · '.$s['ration']['feed']->name : ''), $s['ration'] ? number_format($s['ration']['feed_kg'], 1) : '—', 'kg/día'],
            ['Índice de carga sanitaria', number_format($s['ics'], 2), '/ umbral '.\App\Models\Parameter::get('ics_threshold', 6)],
        ] as [$label, $value, $unit])
            <div class="col-md-3">
                <div class="card kpi h-100"><div class="card-body">
                    <div class="text-secondary small">{{ $label }}</div>
                    <div class="v">{{ $value }} <small class="fs-6 text-secondary fw-normal">{{ $unit }}</small></div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        {{-- Datos del animal --}}
        <div class="col-lg-4">
            <div class="card h-100"><div class="card-body">
                <h2 class="h6 fw-semibold mb-3">Datos del animal</h2>
                <table class="table table-sm mb-0">
                    <tr><td class="text-secondary">Raza</td><td class="text-end fw-semibold">{{ $animal->breed->name }}</td></tr>
                    <tr><td class="text-secondary">Sexo</td><td class="text-end fw-semibold">{{ $animal->sex }}</td></tr>
                    <tr><td class="text-secondary">Lote</td><td class="text-end fw-semibold">{{ $animal->lot->code }} · {{ $animal->lot->name }}</td></tr>
                    <tr><td class="text-secondary">Ingreso</td><td class="text-end fw-semibold">{{ $animal->entry_date->format('d/m/Y') }} · {{ number_format($animal->entry_weight, 0) }} kg</td></tr>
                    <tr><td class="text-secondary">Peso objetivo</td><td class="text-end fw-semibold">{{ number_format($animal->target_weight, 0) }} kg</td></tr>
                    <tr><td class="text-secondary">Etapa</td><td class="text-end fw-semibold">{{ $s['ration']['stage']->name ?? '—' }}</td></tr>
                    <tr><td class="text-secondary">Estado</td><td class="text-end"><span class="badge text-bg-{{ $animal->status === 'Vendido' ? 'secondary' : ($animal->status === 'Listo para venta' ? 'success' : 'primary') }}">{{ $animal->status }}</span></td></tr>
                    @if ($animal->sale)
                        <tr><td class="text-secondary">Venta</td><td class="text-end fw-semibold">{{ $animal->sale->code }} · {{ $animal->sale->sold_at->format('d/m/Y') }} · ${{ number_format($animal->sale->total, 2) }}</td></tr>
                    @endif
                </table>
            </div></div>
        </div>

        {{-- Pesajes --}}
        <div class="col-lg-4">
            <div class="card h-100"><div class="card-body">
                <h2 class="h6 fw-semibold mb-3">Pesajes</h2>
                <table class="table table-sm mb-0">
                    <tr><th>Fecha</th><th>Día</th><th class="text-end">Peso</th></tr>
                    <tr><td>{{ $animal->entry_date->format('d/m/Y') }}</td><td>0</td><td class="text-end fw-semibold">{{ number_format($animal->entry_weight, 1) }} kg</td></tr>
                    @foreach ($animal->weighings as $w)
                        <tr><td>{{ $w->weighed_at->format('d/m/Y') }}</td><td>{{ $animal->entry_date->diffInDays($w->weighed_at) }}</td><td class="text-end fw-semibold">{{ number_format($w->weight_kg, 1) }} kg</td></tr>
                    @endforeach
                </table>
                @if ($s['ration'])
                    <div class="hint mt-2">Factor de ajuste de la ración: {{ number_format($s['ration']['factor'], 2) }} · {{ number_format($s['ration']['dry_matter_kg'], 2) }} kg de materia seca al día.</div>
                @endif
            </div></div>
        </div>

        {{-- IEE y recomendación --}}
        <div class="col-lg-4">
            <div class="card h-100"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-semibold mb-0">Índice de Eficiencia (IEE)</h2>
                    <span><strong class="fs-5">{{ $iee ? number_format($iee['score'], 1) : '—' }}</strong> <x-core-badge :label="$iee['class'] ?? 'No disponible'" /></span>
                </div>
                <table class="table table-sm">
                    @foreach (['C' => 'Crecimiento (35 %)', 'A' => 'Alimentación (30 %)', 'S' => 'Salud (20 %)', 'E' => 'Economía (15 %)'] as $k => $label)
                        <tr><td class="text-secondary">{{ $label }}</td><td class="text-end fw-semibold">{{ $iee ? number_format($iee['components'][$k], 2) : '—' }}</td></tr>
                    @endforeach
                </table>
                <div class="hint mb-3">
                    CA: {{ $iee ? number_format(round($iee['fca'], 6), 2) : '—' }} ·
                    Costo total: ${{ number_format(round($s['costs']['total'], 6), 2) }} ·
                    Valor actual: ${{ number_format(round($s['costs']['value'], 6), 2) }} ·
                    Margen: ${{ number_format(round($s['costs']['margin'], 6), 2) }}
                </div>
                <div class="alert alert-{{ ['continue' => 'primary', 'ready' => 'success', 'sell' => 'danger', 'blocked' => 'secondary'][$rec['code']] ?? 'light' }} mb-0">
                    <strong>Recomendación: {{ $rec['label'] }}</strong><br>{{ $rec['detail'] }}
                </div>
            </div></div>
        </div>
    </div>

    {{-- Gráfica de pesajes --}}
    @if ($animal->weighings->isNotEmpty())
        <div class="card mb-3"><div class="card-body">
            <h2 class="h6 fw-semibold mb-2">Evolución del peso y GDP</h2>
            <x-weight-chart :reg="$reg" :target="$animal->target_weight" />
        </div></div>
    @endif

    {{-- Tratamientos --}}
    <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 fw-semibold mb-0">Tratamientos</h2>
            <a href="{{ route('treatments.create') }}" class="btn btn-sm btn-success">+ Registrar tratamiento</a>
        </div>
        <table class="table align-middle mb-0">
            <tr><th>Fecha</th><th>Medicamento</th><th>Diagnóstico</th><th>Dosis</th><th>Costo</th><th>Fin del retiro</th></tr>
            @forelse ($animal->treatments->sortByDesc('applied_at') as $t)
                <tr>
                    <td>{{ $t->applied_at->format('d/m/Y') }}</td>
                    <td>{{ $t->medicine->name }} <span class="hint">({{ $t->medicine->type }})</span></td>
                    <td>{{ $t->diagnosis }}</td>
                    <td>{{ number_format($t->dose_applied, 2) }} ml</td>
                    <td>${{ number_format($t->cost, 2) }}</td>
                    <td>
                        {{ $t->withdrawal_until->format('d/m/Y') }}
                        @if ($t->withdrawal_until->isFuture())<span class="badge text-bg-secondary">Activo</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-secondary">Sin tratamientos registrados.</td></tr>
            @endforelse
        </table>
    </div></div>
@endsection
