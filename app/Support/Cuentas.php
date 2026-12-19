<?php

namespace App\Support;

use App\Models\CuentaContable;
use Exception;

/**
 * Resuelve cuentas contables por clave lógica (config/cuentas.php).
 */
class Cuentas
{
    public static function codigo(string $clave): string
    {
        $codigo = config('cuentas.'.$clave);
        if (! is_string($codigo) || $codigo === '') {
            throw new Exception("Error de Configuración Contable: la clave de cuenta [{$clave}] no está definida en config/cuentas.php.");
        }

        return $codigo;
    }

    public static function id(string $clave): int
    {
        $codigo = self::codigo($clave);
        $cuenta = CuentaContable::where('codigo', $codigo)->first();
        if (! $cuenta) {
            throw new Exception("Error de Configuración Contable: La cuenta con código [{$codigo}] no existe en el catálogo.");
        }

        return $cuenta->id;
    }
}
