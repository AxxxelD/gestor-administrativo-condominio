<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExigirPermiso
{
    /**
     * Procesa una solicitud entrante.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permiso): Response
    {
        abort_unless($request->user()?->tienePermiso($permiso), 403, 'Tu cuenta no tiene permiso para esta operación.');

        return $next($request);
    }
}
