<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SesionCaja extends Model
{
    protected $table = 'cash_sessions';
    /** Versión del cálculo del efectivo: 1 = sesión anterior al arqueo ligado (2026-12-22), 2 = cálculo actual. */
    public const CALCULO_ANTERIOR = 1;

    public const CALCULO_ACTUAL = 2;

    protected $fillable = [
        'user_id', 'fecha_apertura', 'fecha_cierre',
        'monto_apertura', 'monto_teorico', 'monto_fisico', 'diferencia', 'estado',
        'cash_refund_version', 'fund_evidence',
        'calculo_version', 'monto_apertura_usd', 'hereda_de_sesion_id', 'monto_apertura_heredado',
        'monto_apertura_usd_heredado', 'costo_promedio_usd_heredado', 'diferencia_apertura', 'diferencia_apertura_usd',
        'monto_teorico_usd', 'monto_fisico_usd', 'diferencia_usd', 'monto_retenido', 'monto_retenido_usd',
        'conteo_inicial', 'conteo_inicial_usd', 'conteo_inicial_at', 'reconteo_autorizado_por', 'costo_promedio_usd_cierre',
        'desglose_cierre',
    ];
    protected $casts = ['fund_evidence' => 'array', 'conteo_inicial_at' => 'datetime', 'desglose_cierre' => 'array'];

    /** Toda sesión nueva nace con el cálculo actual (la migración deja las anteriores en 1). */
    protected $attributes = ['calculo_version' => self::CALCULO_ACTUAL];

    /** Sesión con el cálculo anterior: se cierra con él, pero no admite salidas de fondos ligadas. */
    public function esCalculoAnterior(): bool
    {
        return (int) $this->getAttribute('calculo_version') === self::CALCULO_ANTERIOR;
    }

    public function movimientos()
    {
        return $this->hasMany(MovimientoCaja::class, 'sesion_caja_id');
    }

    /** Read legacy columns safely even before the prospective migration exists in a business database. */
    public static function ultimaCerradaTradicional(): ?self
    {
        foreach (self::where('estado', 'cerrada')->orderByDesc('fecha_cierre')->orderByDesc('id')->cursor() as $session) {
            if ($session->getRawOriginal('cash_refund_version') === null) return $session;
        }
        return null;
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }
}
