<?php

namespace App\Services;

use App\Contracts\UnitInventoryAuthorization;
use App\Exceptions\ContabilidadException;
use Illuminate\Support\Facades\DB;

final class UnitInventoryGate
{
    public function configured(): bool
    {
        return config('salon.unit_inventory.enabled', false) === true;
    }

    public function assertAvailable(): void
    {
        if (! $this->configured() || ! app()->environment('testing') || ! app()->bound(UnitInventoryAuthorization::class)) {
            throw new ContabilidadException('Restitución de unidades deshabilitada: requiere capacidad técnica de laboratorio y esquema verificados.');
        }
        if (DB::transactionLevel() === 0) throw new ContabilidadException('El contrato de unidades requiere una transacción activa.');
        if (CapturaConsumoService::activa()) throw new ContabilidadException('No se mezclan las rutas de unidades ordinarias y fraccionables V2.');
        app(UnitInventoryAuthorization::class)->assertFor(DB::connection());
    }
}
