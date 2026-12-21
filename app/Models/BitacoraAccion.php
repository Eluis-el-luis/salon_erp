<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila de la bitácora central (fase D). INMUTABLE: solo se agrega mediante BitacoraService;
 * nunca se actualiza ni se borra (misma regla que el kárdex y AccountingPolicyAudit).
 */
class BitacoraAccion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'bitacora_acciones';

    protected $fillable = [
        'accion', 'ambito', 'resultado', 'usuario_id', 'autorizado_por', 'modo_autorizacion',
        'pantalla', 'metodo', 'ruta', 'documento_tipo', 'documento_id', 'motivo', 'antes', 'despues', 'ip',
    ];

    protected $casts = ['antes' => 'array', 'despues' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('La bitácora es inmutable: no se actualiza.'));
        static::deleting(fn () => throw new \LogicException('La bitácora es inmutable: no se elimina.'));
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function autorizador()
    {
        return $this->belongsTo(Usuario::class, 'autorizado_por');
    }
}
