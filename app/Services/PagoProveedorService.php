<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\{CuentaPorPagar, PagoProveedor};
use App\Support\InventoryDecimal as D;
use App\Support\OrigenSalida;
use Illuminate\Support\Facades\DB;

/** Único caso de uso de abonos: CxP -> pagos -> contabilidad, en la misma conexión. */
class PagoProveedorService
{
    public const MAX_CENTAVOS = 999999999999999; // DECIMAL(15,2).

    public function __construct(private ContabilidadService $contabilidad) {}

    public static function montoCentavos($monto): int
    {
        $centavos = D::scaled($monto, 2, self::MAX_CENTAVOS);
        if ($centavos === 0) throw new ContabilidadException('El importe del abono debe ser mayor que cero.');
        return $centavos;
    }

    public function registrar(int $cuentaId, $monto, string $formaPago, int $usuarioId, ?int $sesionCajaId = null, ?int $cuentaBancariaId = null): PagoProveedor
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $centavos = self::montoCentavos($monto);
        if (!in_array($formaPago, ['efectivo', 'banco'], true)) {
            throw new ContabilidadException('Forma de pago no válida.');
        }

        return DB::transaction(function () use ($cuentaId, $centavos, $formaPago, $usuarioId, $sesionCajaId, $cuentaBancariaId) {
            // La CxP es el mutex compartido con anularFactura. No pedir después el lock de factura.
            $cuenta = $this->bloquearCuenta($cuentaId);
            if (!in_array($cuenta->estado, ['pendiente', 'parcial'], true)) {
                throw new ContabilidadException('La obligación no está en un estado que permita abonos.');
            }
            $original = D::scaled($cuenta->getRawOriginal('monto_original'), 2, self::MAX_CENTAVOS);
            $saldo = D::scaled($cuenta->getRawOriginal('saldo_pendiente'), 2, self::MAX_CENTAVOS);
            $abonado = 0;
            // Lectura actual, no snapshot previo de REPEATABLE READ después de esperar el mutex.
            foreach ($this->pagosActuales($cuenta) as $pago) {
                $importe = self::montoCentavos($pago->getRawOriginal('monto'));
                if ($importe > $original - $abonado) {
                    throw new ContabilidadException('Los pagos de la obligación requieren conciliación.');
                }
                $abonado += $importe;
            }
            if ($saldo > $original || $abonado !== $original - $saldo) {
                throw new ContabilidadException('El saldo no coincide con los abonos registrados. Requiere conciliación.');
            }
            if ($centavos > $saldo) {
                throw new ContabilidadException('El abono de C$ '.D::text($centavos).' supera el saldo pendiente de C$ '.D::text($saldo).'.');
            }

            // Fase 3: el abono sale de una caja abierta (por defecto la de quien paga) o de la cuenta bancaria indicada,
            // bloqueada después de la CxP (mismo orden que la anulación de compra); sin fondos se rechaza sin efectos.
            $origen = $this->resolverOrigen($formaPago, $sesionCajaId, $cuentaBancariaId, $usuarioId, $centavos);

            $importe = D::text($centavos);
            $pago = $this->crearPago([
                'cuenta_por_pagar_id' => $cuenta->id, 'fecha' => now(), 'monto' => $importe,
                'forma_pago' => $formaPago, 'usuario_id' => $usuarioId,
            ]);
            $nuevoSaldo = $saldo - $centavos;
            $this->guardarSaldo($cuenta, D::text($nuevoSaldo), $nuevoSaldo === 0 ? 'pagada' : 'parcial');
            $asientoId = $this->contabilidad->contabilizarPagoProveedor($importe, $pago->id, $formaPago, $this->cuentaContableDeOrigen($origen));
            $this->registrarSalidaDeOrigen($origen, $centavos, (int) $pago->id, $asientoId, (int) $cuenta->id);

            // Bitácora (regla del 2026-12-22): una fila por abono, en la misma transacción; si falla, el abono se revierte.
            app(BitacoraService::class)->registrarOperacion('cxp.abono', 'pago_proveedor', (int) $pago->id, $importe, 'NIO', [
                'cuenta_por_pagar_id' => (int) $cuenta->id,
                'proveedor_id' => (int) $cuenta->provider_id,
                'factura_compra_id' => $cuenta->purchase_invoice_id,
                'forma_pago' => $formaPago,
                'saldo_anterior' => D::text($saldo),
                'saldo_nuevo' => D::text($nuevoSaldo),
                'estado' => $nuevoSaldo === 0 ? 'pagada' : 'parcial',
                'asiento' => 'PXP-PAGO-'.$pago->id,
                'origen' => $origen?->paraBitacora(),
            ], null, null, ['usuario_id' => $usuarioId]);

            return $pago;
        });
    }

    protected function bloquearCuenta(int $id): CuentaPorPagar
    {
        return CuentaPorPagar::lockForUpdate()->findOrFail($id);
    }

    /** Resuelve, bloquea y exige fondos al origen del abono (fase 3). */
    protected function resolverOrigen(string $formaPago, ?int $sesionCajaId, ?int $cuentaBancariaId, int $usuarioId, int $centavos): ?OrigenSalida
    {
        $origenes = app(OrigenFondosService::class);
        $origen = $origenes->resolver($formaPago, $sesionCajaId, $cuentaBancariaId, 'NIO', $usuarioId);
        $origenes->exigirFondos($origen, $centavos / 100);

        return $origen;
    }

    protected function cuentaContableDeOrigen(?OrigenSalida $origen): ?int
    {
        return $origen ? app(OrigenFondosService::class)->cuentaContable($origen) : null;
    }

    protected function registrarSalidaDeOrigen(?OrigenSalida $origen, int $centavos, int $pagoId, $asientoId, int $cxpId): void
    {
        if ($origen) {
            app(OrigenFondosService::class)->registrarSalida($origen, $centavos / 100, 'pago_proveedor', 'pago_proveedor', $pagoId,
                $asientoId ? (int) $asientoId : null, 'Abono a proveedor (CxP #'.$cxpId.')');
        }
    }

    protected function pagosActuales(CuentaPorPagar $cuenta)
    {
        return $cuenta->pagos()->orderBy('id')->lockForUpdate()->get();
    }

    protected function crearPago(array $datos): PagoProveedor { return PagoProveedor::create($datos); }

    protected function guardarSaldo(CuentaPorPagar $cuenta, string $saldo, string $estado): void
    {
        $cuenta->saldo_pendiente = $saldo;
        $cuenta->estado = $estado;
        $cuenta->save();
    }
}
