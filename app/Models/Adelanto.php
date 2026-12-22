<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Adelanto extends Model
{
    use HasFactory;

    protected $table = 'advances';

    protected $fillable = [
        'user_id',
        'client_id', 
        'date',
        'amount',
        'type',      
        'description',
        'reversa_de_id',
    ];

    /** Prefijo de la descripción de las reversiones (también las anteriores a la columna reversa_de_id). */
    public const PREFIJO_REVERSION = 'REVERSIÓN AUTOMÁTICA MOV. #';

    /** Movimiento que este revierte (si es una reversión). */
    public function revierteA()
    {
        return $this->belongsTo(self::class, 'reversa_de_id');
    }

    /** ¿Es una reversión? (columna nueva o descripción de las reversiones antiguas). */
    public function esReversion(): bool
    {
        return $this->reversa_de_id !== null || str_starts_with((string) $this->description, self::PREFIJO_REVERSION);
    }

    // Relación con el Empleado
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }

    // Relación con el Cliente
    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'client_id');
    }

    public function cuotas()
    {
        return $this->hasMany(AdelantoCuota::class, 'adelanto_id')->orderBy('numero_cuota');
    }
}