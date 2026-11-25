<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Permite el acceso solo a los roles indicados en la ruta.
 * Ejemplo: ->middleware('role:admin,vet')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        abort_unless(in_array($request->user()?->role?->code, $roles, true), 403, 'Su rol no tiene acceso a esta sección.');

        return $next($request);
    }
}
