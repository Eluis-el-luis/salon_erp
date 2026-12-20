<?php

use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\VerificarUsuarioActivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Agrega esta línea:
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        // SEG-15: expulsa en la siguiente petición a quien fue dado de baja con sesión abierta.
        $middleware->web(append: [VerificarUsuarioActivo::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            // Los endpoints BI del dashboard (panel/api/*) responden JSON también
            // sin sesión: el fetch() del SPA recibe 401 en lugar de un redirect HTML.
            // El formulario de inventario solicita también errores JSON mediante Accept.
            fn (Request $request) => $request->is('api/*') || $request->is('panel/api/*')
                || ($request->is('inventario', 'inventario/*') && $request->expectsJson()),
        );
    })->create();
