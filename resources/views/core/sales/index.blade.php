@extends('layouts.app')
@section('title', 'Ventas')
@section('content')
    <div class="row g-3 mb-4">
        @foreach ($totals as [$label, $value, $unit])
            <div class="col-md-3"><div class="card kpi h-100"><div class="card-body">
                <div class="text-secondary small">{{ $label }}</div>
                <div class="v">{{ $value }} <small class="fs-6 text-secondary fw-normal">{{ $unit }}</small></div>
            </div></div></div>
        @endforeach
    </div>
    <x-index-header :create="route('sales.create')" label="Registrar venta" description="El total lo calcula el servidor (peso × precio). La venta se bloquea si el animal tiene un período de retiro activo." />
    <div class="card"><div class="card-body">
        <table class="table align-middle">
            <tr><th>Código</th><th>Fecha</th><th>Animal</th><th>Comprador</th><th>Cédula / RUC</th><th>Peso</th><th>Precio/kg</th><th>Total</th><th></th></tr>
            @forelse ($items as $s)
                <tr>
                    <td><strong>{{ $s->code }}</strong></td>
                    <td>{{ $s->sold_at->format('d/m/Y') }}</td>
                    <td><a href="{{ route('animals.show', $s->animal) }}" class="fw-semibold text-success text-decoration-none">{{ $s->animal->tag_number }}</a> <span class="hint">{{ $s->animal->breed->name }}</span></td>
                    <td>{{ $s->buyer_name }}</td>
                    <td>{{ $s->buyer_id_number }}</td>
                    <td>{{ number_format($s->weight_kg, 1) }} kg</td>
                    <td>${{ number_format($s->price_per_kg, 2) }}</td>
                    <td><strong>${{ number_format($s->total, 2) }}</strong></td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('sales.destroy', $s) }}" onsubmit="return confirm('¿Anular esta venta? El animal volverá a En engorde.')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Anular</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-secondary">Aún no hay ventas.</td></tr>
            @endforelse
        </table>
        {{ $items->links() }}
    </div></div>
@endsection
