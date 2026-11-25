@extends('layouts.app')
@section('title', 'Panel de rendimiento')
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

    <div class="card"><div class="card-body">
        <h2 class="h6 fw-semibold">Rendimiento por animal</h2>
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
            <tr><th>Arete</th><th>Raza</th><th>Lote</th><th>Peso actual</th><th>GDP (kg/día)</th><th>ICS</th><th>IEE</th><th>Clasificación</th><th>Recomendación</th><th></th></tr>
            @forelse ($rows as $r)
                <tr>
                    <td><strong>{{ $r['animal']->tag_number }}</strong></td>
                    <td>{{ $r['animal']->breed->name }}</td>
                    <td>{{ $r['animal']->lot->code }}</td>
                    <td>{{ number_format($r['weight'], 1) }} kg</td>
                    <td>{{ $r['gdp'] !== null ? number_format($r['gdp'], 2) : '—' }}</td>
                    <td>{{ number_format($r['ics'], 2) }}</td>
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
                <tr><td colspan="10" class="text-secondary">No hay animales en engorde con esos filtros.</td></tr>
            @endforelse
        </table>
        </div>
        <div class="hint">
            IEE = 100 × (0.35·Crecimiento + 0.30·Alimentación + 0.20·Salud + 0.15·Economía).
            Eficiente ≥ 80 · Normal 60–79 · Bajo rendimiento &lt; 60. "No disponible" = faltan pesajes o registros de alimentación.
        </div>
    </div></div>
@endsection
