@extends('layouts.app')
@section('title', 'Usuarios')
@section('content')
    <x-index-header :create="route('users.create')" label="Nuevo usuario" description="Personas que usan el sistema. El rol define a qué pantallas pueden entrar." />
    <div class="card"><div class="card-body">
        <table class="table align-middle">
            <tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th></th></tr>
            @foreach ($items as $u)
                <tr>
                    <td><strong>{{ $u->full_name }}</strong> @if ($u->id === auth()->id())<span class="hint">(usted)</span>@endif</td>
                    <td>{{ $u->email }}</td>
                    <td>{{ $u->role->name }}</td>
                    <td><span class="badge text-bg-{{ $u->is_active ? 'success' : 'secondary' }}">{{ $u->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                    <x-actions :edit="route('users.edit', $u)" :destroy="route('users.destroy', $u)" />
                </tr>
            @endforeach
        </table>
        {{ $items->links() }}
    </div></div>
@endsection
