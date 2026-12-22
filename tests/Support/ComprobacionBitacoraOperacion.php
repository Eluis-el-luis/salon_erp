<?php

namespace Tests\Support;

use App\Models\BitacoraAccion;

/**
 * Forma comun de las filas de bitacora de operaciones que mueven dinero o inventario (BitacoraService::registrarOperacion):
 * documento enlazado, usuario, monto con dos decimales, moneda y tasa (seis decimales) cuando aplica.
 */
trait ComprobacionBitacoraOperacion
{
    protected function filasDe(string $accion)
    {
        return BitacoraAccion::where('accion', $accion)->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $extra  claves de `despues` que deben coincidir exactamente
     */
    protected function assertFilaDeOperacion(
        BitacoraAccion $fila,
        string $documentoTipo,
        int $documentoId,
        string $monto,
        string $moneda,
        ?string $tasa = null,
        ?int $usuarioId = null,
        array $extra = [],
    ): void {
        $this->assertSame($documentoTipo, $fila->documento_tipo, 'Tipo de documento enlazado.');
        $this->assertSame($documentoId, (int) $fila->documento_id, 'Id del documento enlazado.');
        if ($usuarioId !== null) {
            $this->assertSame($usuarioId, (int) $fila->usuario_id, 'Quien ejecutó la operación.');
        }
        $this->assertSame('ejecutada', $fila->resultado);
        $despues = $fila->despues;
        $this->assertIsArray($despues);
        $this->assertSame($monto, $despues['monto'], 'Monto con dos decimales.');
        $this->assertSame($moneda, $despues['moneda']);
        if ($tasa === null) {
            $this->assertArrayNotHasKey('tasa', $despues, 'Sin tasa cuando no aplica.');
        } else {
            $this->assertSame($tasa, $despues['tasa'], 'Tasa con seis decimales.');
        }
        foreach ($extra as $clave => $valor) {
            $this->assertArrayHasKey($clave, $despues);
            $this->assertEquals($valor, $despues[$clave], "despues.{$clave}");
        }
    }

    /** Hace fallar a la bitácora al escribir: la operación completa debe revertirse. */
    protected function fallarLaBitacora(): void
    {
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });
    }
}
