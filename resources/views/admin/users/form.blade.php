@extends('layouts.app')
@section('title', $item->exists ? 'Editar usuario' : 'Nuevo usuario')
@section('content')
    <x-form-card :action="$item->exists ? route('users.update', $item) : route('users.store')" :method="$item->exists ? 'PUT' : 'POST'" :back="route('users.index')" title="Datos del usuario">
        <div class="row">
            <div class="col"><x-field name="first_name" label="Nombre" :value="$item->first_name" /></div>
            <div class="col"><x-field name="last_name" label="Apellido" :value="$item->last_name" /></div>
        </div>
        <div class="row">
            <div class="col"><x-field name="email" label="Correo" type="email" :value="$item->email" /></div>
            <div class="col"><x-select name="role_id" label="Rol" :options="$roles->pluck('name', 'id')" :value="$item->role_id" /></div>
        </div>
        <div class="row">
            <div class="col"><x-field name="password" label="Contraseña" type="password" :hint="$item->exists ? 'Déjela vacía para no cambiarla. Mínimo 8 caracteres, con letras y números.' : 'Mínimo 8 caracteres, con letras y números.'" /></div>
            <div class="col"><x-field name="password_confirmation" label="Confirmar contraseña" type="password" /></div>
        </div>
        <div class="form-check mb-3">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input @error('is_active') is-invalid @enderror" type="checkbox" name="is_active" value="1" id="is_active" @checked(old('is_active', $item->is_active))>
            <label class="form-check-label" for="is_active">Usuario activo (puede iniciar sesión)</label>
            @error('is_active')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </x-form-card>
@endsection
