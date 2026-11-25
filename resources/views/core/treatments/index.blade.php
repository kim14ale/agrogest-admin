@extends('layouts.app')
@section('title', 'Tratamientos')
@section('content')
    <x-index-header :create="route('treatments.create')" label="Registrar tratamiento" description="La dosis, el costo y el fin del retiro los calcula el Core según el peso del animal." />
    <div class="card"><div class="card-body">
        <table class="table align-middle">
            <tr><th>Fecha</th><th>Animal</th><th>Medicamento</th><th>Diagnóstico</th><th>Dosis</th><th>Fin del retiro</th><th>Veterinario</th><th></th></tr>
            @forelse ($items as $t)
                <tr>
                    <td>{{ $t->applied_at->format('d/m/Y') }}</td>
                    <td><a href="{{ route('animals.show', $t->animal) }}" class="fw-semibold text-success text-decoration-none">{{ $t->animal->tag_number }}</a> <span class="hint">{{ $t->animal->lot->code }}</span></td>
                    <td>{{ $t->medicine->name }}</td>
                    <td>{{ $t->diagnosis }}</td>
                    <td>{{ number_format($t->dose_applied, 2) }} ml</td>
                    <td>{{ $t->withdrawal_until->format('d/m/Y') }} @if ($t->withdrawal_until->isFuture())<span class="badge text-bg-secondary">Activo</span>@endif</td>
                    <td>{{ $t->user->full_name }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('treatments.destroy', $t) }}" onsubmit="return confirm('¿Eliminar este tratamiento?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Eliminar</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-secondary">Sin tratamientos.</td></tr>
            @endforelse
        </table>
        {{ $items->links() }}
    </div></div>
@endsection
