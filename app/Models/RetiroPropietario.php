<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RetiroPropietario extends Model
{
    use HasFactory;

    protected $table = 'retiros_propietario';

    protected $fillable = [
        'fecha',
        'monto',
        'moneda',
        'metodo_pago',
        'concepto',
        'user_id',
        'tasa_oficial',   // fase 3: retiro en USD, tasa oficial del día del retiro
        'monto_nio',      // fase 3: valor en córdobas contra patrimonio
    ];

    protected $casts = [
        'fecha' => 'date',
        'monto' => 'decimal:2',
        'tasa_oficial' => 'decimal:6',
        'monto_nio' => 'decimal:2',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }
}