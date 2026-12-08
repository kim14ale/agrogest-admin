<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

/** Gestión de usuarios y su rol (solo administrador). */
class UserController extends Controller
{
    public function index()
    {
        return view('admin.users.index', ['items' => User::with('role')->orderBy('first_name')->paginate(15)]);
    }

    public function create()
    {
        return view('admin.users.form', ['item' => new User(['is_active' => true]), 'roles' => Role::orderBy('id')->get()]);
    }

    public function store(UserRequest $request)
    {
        User::create($request->validated());

        return redirect()->route('users.index')->with('ok', 'Usuario creado correctamente.');
    }

    public function edit(User $user)
    {
        return view('admin.users.form', ['item' => $user, 'roles' => Role::orderBy('id')->get()]);
    }

    public function update(UserRequest $request, User $user)
    {
        $data = $request->validated();
        if (empty($data['password'])) {
            unset($data['password']); // contraseña vacía = no se cambia
        }
        $user->update($data);

        return redirect()->route('users.index')->with('ok', 'Usuario actualizado correctamente.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'No puede eliminar su propio usuario.');
        }
        if ($user->hasRole('admin') && User::whereHas('role', fn ($q) => $q->where('code', 'admin'))->count() === 1) {
            return back()->with('error', 'No se puede eliminar al único administrador.');
        }
        try {
            $user->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el usuario tiene registros (pesajes, tratamientos o ventas). Desactívelo en su lugar.');
        }

        return redirect()->route('users.index')->with('ok', 'Usuario eliminado.');
    }
}
