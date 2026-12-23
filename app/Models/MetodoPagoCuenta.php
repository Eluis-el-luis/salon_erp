<?php

namespace App\Models;

use App\Exceptions\ContabilidadException;
use Illuminate\Database\Eloquent\Model;

/**
 * Fase 2a: método de pago no efectivo + moneda -> cuenta bancaria que recibe el cobro. Sin fila, el cobro se rechaza:
 * nunca se usa otra cuenta por defecto. La edita solo Álvaro (Bancos → Cuentas por método de pago).
 */
class MetodoPagoCuenta extends Model
{
    /** Métodos de pago que entran a un banco (los del POS: tarjeta o transferencia por banco). */
    public const METODOS = ['bac', 'lafise'];

    public const MONEDAS = ['NIO', 'USD'];

    protected $table = 'metodo_pago_cuentas';

    protected $fillable = ['metodo', 'moneda', 'cuenta_bancaria_id', 'actualizado_por'];

    public function cuentaBancaria()
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_bancaria_id');
    }

    public static function esBancario(?string $metodo): bool
    {
        return $metodo !== null && $metodo !== '' && $metodo !== 'efectivo';
    }

    /**
     * Cuenta bancaria configurada para el método y la moneda. Rechaza con un mensaje claro si no hay asignación, si la
     * cuenta está inactiva o si su moneda no es la del cobro.
     */
    public static function cuentaPara(string $metodo, string $moneda): CuentaBancaria
    {
        $metodo = strtolower($metodo);
        $moneda = strtoupper($moneda);
        $etiqueta = strtoupper($metodo).' en '.$moneda;

        $fila = static::where('metodo', $metodo)->where('moneda', $moneda)->first();
        if (! $fila) {
            throw new ContabilidadException(
                "No hay una cuenta bancaria configurada para cobros {$etiqueta}. Álvaro debe asignarla en Bancos → "
                .'Cuentas por método de pago antes de cobrar así. No se registró nada.'
            );
        }

        $cuenta = CuentaBancaria::with(['moneda', 'banco'])->find($fila->cuenta_bancaria_id);
        if (! $cuenta || ! $cuenta->activa) {
            throw new ContabilidadException("La cuenta bancaria asignada a los cobros {$etiqueta} está inactiva. No se registró nada.");
        }
        if (strtoupper((string) $cuenta->moneda?->codigo) !== $moneda) {
            throw new ContabilidadException(
                "La cuenta bancaria asignada a los cobros {$etiqueta} ({$cuenta->etiqueta()}) no es en {$moneda}. Corrija la asignación. No se registró nada."
            );
        }
        if (! $cuenta->cuenta_contable_id) {
            throw new ContabilidadException("La cuenta bancaria {$cuenta->etiqueta()} no tiene cuenta contable asignada. No se registró nada.");
        }

        return $cuenta;
    }
}
