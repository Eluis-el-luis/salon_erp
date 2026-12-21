<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Autorizador delegado por Álvaro para una acción concreta (D8). Álvaro no se guarda aquí. */
class AccionAutorizador extends Model
{
    protected $table = 'accion_autorizadores';

    protected $fillable = ['accion', 'user_id', 'creado_por'];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }
}
