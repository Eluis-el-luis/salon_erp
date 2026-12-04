<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SesionCaja extends Model
{
    protected $table = 'cash_sessions';
    protected $fillable = [
        'user_id', 'fecha_apertura', 'fecha_cierre', 
        'monto_apertura', 'monto_teorico', 'monto_fisico', 'diferencia', 'estado',
        'cash_refund_version', 'fund_evidence',
    ];
    protected $casts = ['fund_evidence' => 'array'];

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
