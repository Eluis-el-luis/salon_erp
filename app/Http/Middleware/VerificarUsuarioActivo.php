<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEG-15: si el usuario autenticado fue dado de baja (is_active = false) mientras
 * tenía la sesión abierta, se cierra su sesión en la siguiente petición. Redirige al
 * login con el mensaje genérico (401 JSON en peticiones de API/SPA). Los visitantes
 * sin sesión pasan sin cambios.
 */
class VerificarUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = Auth::user();

        if ($usuario && ! $usuario->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $mensaje = 'Las credenciales no coinciden con nuestros registros.';

            if ($request->expectsJson() || $request->is('api/*', 'panel/api/*')) {
                return response()->json(['message' => $mensaje], 401);
            }

            return redirect('/login')->withErrors(['email' => $mensaje]);
        }

        return $next($request);
    }
}
