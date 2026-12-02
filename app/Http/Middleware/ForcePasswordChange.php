<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps accounts with a first-login credential out of the panel until the
 * password is changed. The change page itself and logout stay reachable.
 */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs('filament.*.auth.logout')) {
            return $next($request);
        }

        $path = Filament::getPanel('dashboard')->getPath().'/cambiar-contrasena';

        if ($request->is($path)) {
            return $next($request);
        }

        return redirect()->to($path);
    }
}
