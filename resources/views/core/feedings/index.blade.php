@extends('layouts.app')
@section('title', 'Alimentación')
@section('content')
    <div class="card mb-4"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h2 class="h6 fw-semibold mb-0">Ración diaria recomendada por lote</h2>
                <div class="hint">Suma de las raciones ajustadas de cada animal: peso × consumo de su etapa × factor de ajuste ÷ materia seca del alimento.</div>
            </div>
            <a href="{{ route('feedings.create') }}" class="btn btn-success">+ Registrar alimentación</a>
        </div>
        <table class="table align-middle mb-0">
            <tr><th>Lote</th><th>Alimento</th><th>Animales</th><th>Materia seca</th><th>Ración del día</th><th>Costo diario</th></tr>
            @foreach ($rations as $r)
                <tr>
                    <td><strong>{{ $r['lot']->code }}</strong> · {{ $r['lot']->name }}</td>
                    <td>{{ $r['lot']->feed->name }}</td>
                    <td>{{ $r['animals'] }}</td>
                    <td>{{ number_format($r['dry_matter_kg'], 1) }} kg</td>
                    <td><strong>{{ number_format($r['feed_kg'], 1) }} kg</strong></td>
                    <td>${{ number_format($r['daily_cost'], 2) }}</td>
                </tr>
            @endforeach
        </table>
    </div></div>

    <div class="card"><div class="card-body">
        <h2 class="h6 fw-semibold">Alimento entregado</h2>
        <table class="table align-middle">
            <tr><th>Fecha</th><th>Lote</th><th>Alimento</th><th>Cantidad</th><th>Registrado por</th><th></th></tr>
            @forelse ($items as $f)
                <tr>
                    <td>{{ $f->fed_at->format('d/m/Y') }}</td><td><strong>{{ $f->lot->code }}</strong></td><td>{{ $f->feed->name }}</td>
                    <td>{{ number_format($f->quantity_kg, 2) }} kg</td><td>{{ $f->user->full_name }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('feedings.destroy', $f) }}" onsubmit="return confirm('¿Eliminar este registro? El alimento vuelve al stock.')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Eliminar</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-secondary">Sin registros.</td></tr>
            @endforelse
        </table>
        {{ $items->links() }}
    </div></div>
@endsection
