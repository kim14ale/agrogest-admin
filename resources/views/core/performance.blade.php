@extends('layouts.app')
@section('title', $reviewOnly ? 'Animales en revisión' : 'Panel de rendimiento')
@section('content')
    <div class="row g-3 mb-4">
        @foreach ($kpis as [$label, $value, $unit])
            <div class="col">
                <div class="card kpi h-100"><div class="card-body">
                    <div class="text-secondary small">{{ $label }}</div>
                    <div class="v">{{ $value }} <small class="fs-6 text-secondary fw-normal">{{ $unit }}</small></div>
                </div></div>
            </div>
        @endforeach
    </div>

    @if ($reviewOnly)
        <div class="alert alert-warning">
            Animales con <strong>índice de carga sanitaria (ICS) mayor a {{ rtrim(rtrim(number_format($threshold, 1), '0'), '.') }}</strong>:
            recibieron muchos medicamentos en poco tiempo y deben ser revisados por el veterinario antes de aplicar otro tratamiento.
        </div>
    @endif

    <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
            <h2 class="h6 fw-semibold">{{ $reviewOnly ? 'Animales marcados para revisión' : 'Rendimiento por animal' }}</h2>
            @if (auth()->user()->hasRole('admin'))
                <form method="POST" action="{{ route('performance.run') }}" class="text-end">
                    @csrf
                    <button class="btn btn-sm btn-outline-success">Ejecutar tarea diaria ahora</button>
                    <div class="hint">Última ejecución: {{ $lastRun ?? 'aún no se ha ejecutado' }}</div>
                </form>
            @endif
        </div>
        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-md-3">
                <label class="form-label mb-1">Ingreso desde</label>
                <input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="form-control @error('from') is-invalid @enderror">
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1">Evaluar a la fecha</label>
                <input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="form-control @error('to') is-invalid @enderror">
                @error('to')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1">Lote</label>
                <select name="lot_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach ($lots as $l)
                        <option value="{{ $l->id }}" @selected(request('lot_id') == $l->id)>{{ $l->code }} · {{ $l->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-success px-4">Buscar</button></div>
        </form>

        <div class="table-responsive">
        <table class="table align-middle">
            <tr><th>Arete</th><th>Raza</th><th>Lote</th><th>Peso actual</th><th>GDP (kg/día)</th><th>CA</th><th>ICS</th><th>IEE</th><th>Clasificación</th><th>Recomendación</th><th></th></tr>
            @forelse ($rows as $r)
                <tr>
                    <td><strong>{{ $r['animal']->tag_number }}</strong></td>
                    <td>{{ $r['animal']->breed->name }}</td>
                    <td>{{ $r['animal']->lot->code }}</td>
                    <td>{{ number_format($r['weight'], 1) }} kg</td>
                    <td>{{ $r['gdp'] !== null ? number_format($r['gdp'], 2) : '—' }}</td>
                    <td>{{ $r['iee'] ? number_format(round($r['iee']['fca'], 6), 2) : '—' }}</td>
                    <td class="{{ $r['ics'] > $threshold ? 'text-danger fw-bold' : '' }}">{{ number_format($r['ics'], 2) }}</td>
                    <td><strong>{{ $r['iee'] ? number_format($r['iee']['score'], 1) : '—' }}</strong></td>
                    <td><x-core-badge :label="$r['iee']['class'] ?? 'No disponible'" /></td>
                    <td>
                        <x-core-badge :label="$r['recommendation']['label']" />
                        @if ($r['recommendation']['code'] === 'continue')
                            <span class="hint">{{ $r['recommendation']['days_to_target'] }} días</span>
                        @endif
                    </td>
                    <td><a href="{{ route('animals.show', $r['animal']) }}" class="btn btn-sm btn-outline-success">Ver ficha</a></td>
                </tr>
            @empty
                <tr><td colspan="11" class="text-secondary">{{ $reviewOnly ? 'Ningún animal supera el umbral del ICS.' : 'No hay animales en engorde con esos filtros.' }}</td></tr>
            @endforelse
        </table>
        </div>
        <div class="hint">
            CA = conversión alimenticia (kg de alimento por kg ganado; menos es mejor).
            IEE = 100 × (0.35·Crecimiento + 0.30·Alimentación + 0.20·Salud + 0.15·Economía).
            Eficiente ≥ 80 · Normal 60–79 · Bajo rendimiento &lt; 60. "No disponible" = faltan pesajes o registros de alimentación.
        </div>
    </div></div>
@endsection
