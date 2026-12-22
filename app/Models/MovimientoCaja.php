<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Entrada o salida de efectivo de una sesión de caja que no queda ligada por otra tabla (los cobros viven en `pagos`,
 * los depósitos y transferencias en `transferencias` y la mesa de cambio en `operaciones_cambio`). Inmutable: una
 * corrección es un movimiento inverso con `revierte_id`.
 */
class MovimientoCaja extends Model
{
    public const ENTRADA = 'entrada';

    public const SALIDA = 'salida';

    protected $table = 'movimientos_caja';

    protected $fillable = [
        'sesion_caja_id', 'moneda', 'sentido', 'monto', 'tasa', 'tipo', 'documento_tipo', 'documento_id',
        'asiento_contable_id', 'user_id', 'revierte_id', 'descripcion', 'fecha',
    ];

    protected $casts = ['fecha' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Los movimientos de caja son inmutables: se corrigen con un movimiento inverso.'));
        static::deleting(fn () => throw new \LogicException('Los movimientos de caja no se eliminan: se corrigen con un movimiento inverso.'));
    }

    public function sesion()
    {
        return $this->belongsTo(SesionCaja::class, 'sesion_caja_id');
    }

    /** Importe con signo: positivo si entra a la caja, negativo si sale. */
    public function importeConSigno(): float
    {
        return $this->sentido === self::ENTRADA ? (float) $this->monto : -(float) $this->monto;
    }
}
