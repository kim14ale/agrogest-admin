<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Usuarios del sistema. La contraseña y el rol son datos sensibles:
 * se validan en el servidor y nunca puede quedar el sistema sin un administrador activo.
 */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'first_name' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            'last_name' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user?->id)],
            // Obligatoria al crear; al editar, vacía = no cambiar.
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)->letters()->numbers()],
            'role_id' => [
                'required', 'integer', 'exists:roles,id',
                // No se puede quitar el rol de administrador al último administrador activo.
                function (string $attr, $value, Closure $fail) use ($user) {
                    if ($user && $this->isLastActiveAdmin($user) && (int) $value !== (int) Role::where('code', 'admin')->value('id')) {
                        $fail('No se puede cambiar el rol: es el único administrador activo del sistema.');
                    }
                },
            ],
            'is_active' => [
                'boolean',
                function (string $attr, $value, Closure $fail) use ($user) {
                    if ($user && ! $value && $user->id === $this->user()->id) {
                        $fail('No puede desactivar su propio usuario.');
                    } elseif ($user && ! $value && $this->isLastActiveAdmin($user)) {
                        $fail('No se puede desactivar al único administrador activo.');
                    }
                },
            ],
        ];
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return $user->hasRole('admin') && $user->is_active
            && User::where('is_active', true)->whereHas('role', fn ($q) => $q->where('code', 'admin'))->count() === 1;
    }

    public function messages(): array
    {
        return [
            'first_name.regex' => 'El nombre solo puede contener letras.',
            'last_name.regex' => 'El apellido solo puede contener letras.',
            'email.unique' => 'Ya existe un usuario con ese correo.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.letters' => 'La contraseña debe tener al menos una letra.',
            'password.numbers' => 'La contraseña debe tener al menos un número.',
        ];
    }

    public function attributes(): array
    {
        return ['first_name' => 'nombre', 'last_name' => 'apellido', 'email' => 'correo', 'password' => 'contraseña', 'role_id' => 'rol', 'is_active' => 'estado'];
    }
}
