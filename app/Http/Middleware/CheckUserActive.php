<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            abort_unless($request->user()->hasActiveAccess(), 403, 'La cuenta o el perfil de asesor no tiene acceso activo.');
        }

        return $next($request);
    }
}
