<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Prepara datos de una petición para escribirlos en storage/logs sin secretos.
 * Enmascara (a cualquier profundidad) PIN de supervisor/seguridad, contraseñas y
 * tokens, y conserva el resto para poder diagnosticar el error.
 */
final class LogSeguro
{
    private const CLAVES_SECRETAS = [
        'pin_supervisor', 'pin_seguridad', 'pin',
        'password', 'password_confirmation', 'current_password',
        '_token', 'token',
    ];

    public const MASCARA = '[oculto]';

    public static function datos(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (is_string($clave) && in_array(strtolower($clave), self::CLAVES_SECRETAS, true)) {
                $datos[$clave] = self::MASCARA;
            } elseif (is_array($valor)) {
                $datos[$clave] = self::datos($valor);
            }
        }

        return $datos;
    }

    /** Cuerpo de la petición (la actual si no se indica) sin secretos. */
    public static function peticion(?Request $request = null): array
    {
        return self::datos(($request ?? request())->all());
    }
}
