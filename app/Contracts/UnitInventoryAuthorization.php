<?php

namespace App\Contracts;

use Illuminate\Database\Connection;

/** Capacidad de ensayo: el proveedor futuro debe verificar PDO/identidad, grants,
 * esquema/constraints y autorización de corrida. No se entrega proveedor activo.
 */
interface UnitInventoryAuthorization
{
    public function assertFor(Connection $connection): void;
}
