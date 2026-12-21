<?php

namespace App\Support;

use App\Models\Usuario;

/**
 * Resultado de autorizar una acción (fase D): quién la pidió, quién dio el PIN y cómo.
 * El controlador lo entrega a BitacoraService::registrar() dentro de su transacción.
 */
final class Autorizacion
{
    public function __construct(
        public readonly Usuario $solicitante,
        public readonly ?Usuario $autorizador,
        /** pin_autorizador | pin_propio | sin_pin_propietario | ninguno */
        public readonly string $modo,
    ) {}

    /** Campos para BitacoraService::registrar(). */
    public function paraBitacora(): array
    {
        return [
            'usuario_id' => $this->solicitante->id,
            'autorizado_por' => $this->autorizador?->id,
            'modo' => $this->modo,
        ];
    }
}
