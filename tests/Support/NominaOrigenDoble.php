<?php

namespace Tests\Support;

use App\Models\ColillaNomina;
use App\Services\NominaService;
use App\Support\OrigenSalida;

/**
 * NominaService para las pruebas unitarias con almacenamiento en memoria (sin SQL): el origen del pago (fase 3: caja o
 * cuenta bancaria, con fondos) no se resuelve contra la base; se anotan las llamadas. Sin origen, el asiento NOM-* usa
 * el mapeo anterior de la cuenta de fondos, de modo que los contratos contables de esas pruebas no cambian. El origen
 * real se prueba con base de datos en tests/Feature/Caja/NominaConOrigenTest.php.
 */
class NominaOrigenDoble extends NominaService
{
    /** @var array<int, array> */
    public array $llamadasOrigen = [];

    protected function resolverOrigenPago(string $metodoPago, array $datos): ?OrigenSalida
    {
        $this->llamadasOrigen[] = ['resolver', $metodoPago];

        return null;
    }

    protected function exigirFondosOrigen(?OrigenSalida $origen, float $monto): void
    {
        $this->llamadasOrigen[] = ['fondos', round($monto, 2)];
    }

    protected function registrarPagoDeOrigen(?OrigenSalida $origen, ColillaNomina $colilla, float $monto, int $asientoId): void
    {
        $this->llamadasOrigen[] = ['salida', round($monto, 2)];
    }

    protected function reintegrarPagoDeColilla(ColillaNomina $colilla, int $reversaId): void
    {
        $this->llamadasOrigen[] = ['reintegro', (int) $colilla->id];
    }
}
