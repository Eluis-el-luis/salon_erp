<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\Cita;
use App\Models\FacturaCompra;
use App\Models\MovimientoCaja;
use App\Models\Notification;
use App\Models\SesionCaja;
use App\Models\Venta;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

/**
 * FLUJO DE PRE-APROBACIÓN DE TRANSACCIONES SENSIBLES (octubre 2026).
 *
 * Las operaciones sensibles NO tocan el Libro Diario al crearse: quedan
 * retenidas en estado 'pendiente_aprobacion' (sales / purchase_invoices)
 * y solo un supervisor (Álvaro o Administrador) las despacha a contabilidad.
 *
 * - Ventas retenidas: el documento + detalles + consumos reales ya existen,
 *   pero NO se descuenta inventario, NO se registra libro de pagos, NO se
 *   mueven divisas, NO hay comisiones y NO hay asiento. El payload del libro
 *   de pagos se conserva en sales.payload_aprobacion y se ejecuta íntegro
 *   al aprobar (misma ruta de código que el POS vía LibroPagosService).
 * - Compras retenidas: el documento y sus líneas existen, pero NO hay stock,
 *   lotes, kárdex, CxP ni asiento (los ejecuta CompraService::aprobarFactura).
 * - Rechazar una transacción retenida solo cambia el estado (nunca tuvo
 *   efectos): ventas -> 'anulada' con el motivo como auditoría; compras ->
 *   'anulada'.
 *
 * Umbrales: config('salon.aprobaciones') define los montos (C$) que activan
 * la retención automática; las ventas creadas por un rol supervisor están
 * exentas. Un flag explícito del formulario fuerza la retención siempre.
 */
class AprobacionService
{
    /**
     * ¿Esta venta de mostrador debe retenerse para aprobación?
     * Las ventas creadas por un rol supervisor nunca se retienen por umbral.
     */
    public function requiereAprobacionVenta(float $total, ?string $rolCreador = null, bool $flagExplicito = false): bool
    {
        if ($flagExplicito) {
            return true;
        }

        $umbral = (float) config('salon.aprobaciones.monto_venta', 0);
        if ($umbral <= 0) {
            return false;
        }

        $esSupervisor = $rolCreador && in_array($rolCreador, config('salon.aprobaciones.roles_supervisor', ['alvaro', 'admin']), true);

        return !$esSupervisor && $total >= $umbral;
    }

    /**
     * ¿Esta compra debe retenerse para aprobación? El umbral aplica a
     * cualquier creador (gobernanza: compras grandes las aprueba Álvaro).
     */
    public function requiereAprobacionCompra(float $total, ?string $rolCreador = null, bool $flagExplicito = false): bool
    {
        if ($flagExplicito) {
            return true;
        }

        $umbral = (float) config('salon.aprobaciones.monto_compra', 0);

        return $umbral > 0 && $total >= $umbral;
    }

    /**
     * Cola de supervisión: ventas y compras retenidas con sus relaciones mínimas.
     */
    public function pendientes(): array
    {
        return [
            'ventas' => Venta::with(['cliente:id,name', 'cajero:id,name,role'])
                ->where('status', Venta::ESTADO_PENDIENTE_APROBACION)
                ->orderBy('created_at')
                ->get(),
            'compras' => FacturaCompra::with(['proveedor:id,name', 'usuario:id,name'])
                ->where('estado', FacturaCompra::ESTADO_PENDIENTE_APROBACION)
                ->orderBy('created_at')
                ->get(),
        ];
    }

    /**
     * APRUEBA una venta retenida: ejecuta en UNA transacción atómica el
     * inventario, el libro de pagos (con divisas), el asiento contable y
     * las comisiones; marca el documento como pagada con la auditoría del
     * aprobador.
     */
    public function aprobarVenta(int $ventaId, ?int $aprobadorId = null): Venta
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        return DB::transaction(function () use ($ventaId, $aprobadorId) {
            $venta = app(AgendaService::class)->bloquearVenta($ventaId, true);
            $sharedLevel = PrestacionCompartidaService::nueva($venta) ? DB::transactionLevel() : null;
            try {
            $venta->load('detalles');

            if ($venta->status !== Venta::ESTADO_PENDIENTE_APROBACION) {
                throw new ContabilidadException(
                    'La factura #'.$venta->id.' no está retenida para aprobación (estado: '.$venta->status.').'
                );
            }

            // No recalcular tarifas históricas: validar cantidades e importes guardados antes de efectos.
            app(CarritoVentaService::class)->validarDocumento($venta);
            if (PrestacionCompartidaService::nueva($venta)) app(ComisionService::class)->prepararParticipaciones($venta);

            // 1. Inventario físico (insumos por fórmula + productos)
            (new InventarioService)->descontarPorVenta($venta);

            // 2. Libro de pagos + divisas físicas (payload guardado al crear)
            $payload = $venta->payload_aprobacion ?? [];
            $pagosRaw = $payload['payments'] ?? null;

            if (is_array($pagosRaw) && count($pagosRaw) > 0) {
                $tasaReferencia = (float) ($pagosRaw[0]['tasa'] ?? 1);

                // CAJ-03: la venta guarda la caja donde se cobró. Si esa caja ya cerró, su efectivo se contó en ese
                // arqueo (línea de retenidas) y pasó al turno siguiente: los pagos se ligan a ella sin mover efectivo.
                $original = $venta->sesion_caja_id ? SesionCaja::whereKey($venta->sesion_caja_id)->lockForUpdate()->first() : null;
                if ($original && $original->estado !== 'abierta') {
                    app(LibroPagosService::class)->registrar(
                        $venta, (float) $venta->total, $pagosRaw, $tasaReferencia, $payload['change_currency'] ?? null, $original, true
                    );
                    $pagosRaw = null; // ya registrado
                }
            }

            if (is_array($pagosRaw) && count($pagosRaw) > 0) {
                // Las divisas cobradas están en la caja donde se cobró la venta; en ventas anteriores a ese dato, en el
                // turno del cajero que la registró y, si no existe, en el turno abierto del aprobador.
                $sesionDivisas = $original
                    ?? SesionCaja::where('user_id', $venta->cashier_id)->where('estado', 'abierta')->first()
                    ?? SesionCaja::where('user_id', $aprobadorId ?? auth()->id())->where('estado', 'abierta')->first();

                $hayUsdEfectivo = collect($pagosRaw)->contains(
                    fn ($p) => ($p['moneda'] ?? null) === 'usd' && ($p['metodo'] ?? null) === 'efectivo'
                );

                if ($hayUsdEfectivo && !$sesionDivisas) {
                    throw new ContabilidadException(
                        'La factura tiene cobros en dólares y no hay un turno de caja abierto para registrar las divisas. '.
                        'El cajero debe abrir su turno antes de aprobar esta venta.'
                    );
                }

                app(LibroPagosService::class)->registrar(
                    $venta,
                    (float) $venta->total,
                    $pagosRaw,
                    $tasaReferencia,
                    $payload['change_currency'] ?? null,
                    $sesionDivisas
                );
            }

            $venta->load('detalles', 'pagos');

            // 3. Asiento contable del ingreso (el asiento solo existe al aprobar)
            $contabilidad = new ContabilidadService;
            $contabilidad->contabilizarVenta($venta);

            // 4. Comisiones congeladas de la venta
            app(ComisionService::class)->registrarPorVenta($venta);

            // 5. Estado final + auditoría de aprobación
            $venta->update([
                'status' => Venta::ESTADO_PAGADA,
                'aprobada_por' => $aprobadorId ?? auth()->id(),
                'aprobada_at' => now(),
                'payload_aprobacion' => null,
            ]);

            // 6. Marcar notificaciones relacionadas como leídas (venta aprobada)
            Notification::where('data->sale_id', $venta->id)
                ->where('type', NotificationService::TYPE_VENTA_PENDIENTE_APROBACION)
                ->where('read', false)
                ->update(['read' => true, 'read_at' => now()]);

            // 7. NOTIFICACIÓN AL CAJERO: venta aprobada
            app(NotificationService::class)->createForCashier(
                $venta->cashier_id,
                NotificationService::TYPE_VENTA_APROBADA,
                'Venta aprobada',
                "Tu venta #{$venta->id} por C$ {$venta->total} fue aprobada y contabilizada.",
                ['sale_id' => $venta->id, 'url' => "/mis-aprobaciones", 'monto' => $venta->total],
                'high'
            );

            // 8. Citas asociadas: se completan recién al aprobar
            if ($venta->appointment_id) {
                app(AgendaService::class)->completarDesdeVenta([(int)$venta->appointment_id], $venta->id);
            }

            return $venta->fresh();
            } catch (\Throwable $error) {
                // Cerrar niveles internos filtrados por un Error antes del rollback exterior de Laravel.
                if ($sharedLevel !== null && DB::transactionLevel() > $sharedLevel) DB::rollBack($sharedLevel);
                throw $error;
            }
        });
    }

    /**
     * RECHAZA una venta retenida. Nunca tuvo efectos contables ni de inventario:
     * el documento pasa a 'anulada' con el motivo como registro de auditoría. Si su
     * caja ya cerró, el efectivo cobrado se devuelve desde una caja abierta
     * (devolverEfectivoRetenido, decisión 4).
     */
    public function rechazarVenta(int $ventaId, string $motivo, ?int $aprobadorId = null, ?int $cajaDevolucionId = null): Venta
    {
        return DB::transaction(function () use ($ventaId, $motivo, $aprobadorId, $cajaDevolucionId) {
            $venta = Venta::lockForUpdate()->findOrFail($ventaId);

            if ($venta->status !== Venta::ESTADO_PENDIENTE_APROBACION) {
                throw new ContabilidadException(
                    'La factura #'.$venta->id.' no está retenida para aprobación (estado: '.$venta->status.').'
                );
            }

            $this->devolucionDeRetenida = $this->devolverEfectivoRetenido($venta, $cajaDevolucionId, $aprobadorId ?? auth()->id());

            $venta->update([
                'status' => Venta::ESTADO_ANULADA,
                'anulada_at' => now(),
                'anulada_por' => $aprobadorId ?? auth()->id(),
                'motivo_anulacion' => '[Rechazada en aprobación] '.$motivo,
                'payload_aprobacion' => null,
            ]);

            // NOTIFICACIÓN AL CAJERO: venta rechazada
            app(NotificationService::class)->createForCashier(
                $venta->cashier_id,
                NotificationService::TYPE_VENTA_RECHAZADA,
                'Venta rechazada',
                "Tu venta #{$venta->id} por C$ {$venta->total} fue rechazada. Motivo: {$motivo}",
                ['sale_id' => $venta->id, 'url' => "/mis-aprobaciones", 'monto' => $venta->total, 'motivo' => $motivo],
                'high'
            );

            return $venta->fresh();
        });
    }

    /** Devolución que hizo el último rechazo (para la bitácora del controlador); null si no movió efectivo. */
    public ?array $devolucionDeRetenida = null;

    /**
     * CAJ-03 / decisión 4. Si la caja donde se cobró la venta sigue abierta, rechazar no mueve nada: el efectivo nunca
     * entró al esperado y se devuelve del mismo cajón. Si esa caja ya cerró, el efectivo se contó en su arqueo y pasó
     * al turno siguiente: sale de la caja abierta que elige quien rechaza (por defecto, la del cajero original), con el
     * mismo rechazo de fondos insuficientes que cualquier salida. Sin caja abierta, no se rechaza.
     */
    protected function devolverEfectivoRetenido(Venta $venta, ?int $cajaDevolucionId, int $usuarioId): ?array
    {
        $original = $venta->sesion_caja_id ? SesionCaja::whereKey($venta->sesion_caja_id)->lockForUpdate()->first() : null;
        if (! $original || $original->estado === 'abierta') {
            return null;
        }
        $turno = app(EfectivoTurnoService::class);
        $neto = $turno->efectivoDeRetenida($venta);
        if ($neto === null) {
            return null;
        }

        $cajaId = $cajaDevolucionId ?: SesionCaja::where('user_id', $venta->cashier_id)->where('estado', 'abierta')->value('id');
        $caja = $cajaId ? $turno->bloquear((int) $cajaId) : null;
        if (! $caja || $caja->estado !== 'abierta' || CashRefundFunds::marked($caja)) {
            throw new ContabilidadException(
                'La caja donde se cobró la factura #'.$venta->id.' ya cerró y su efectivo pasó al turno siguiente. '
                .'Elige una caja abierta de donde devolver C$ '.number_format($neto['nio'], 2)
                .($neto['usd'] != 0 ? ' y US$ '.number_format($neto['usd'], 2) : '').' al cliente. No se rechazó la venta.'
            );
        }
        if ($neto['nio'] > 0 && $turno->esperadoNio($caja) < $neto['nio']) {
            throw new ContabilidadException('Efectivo insuficiente en la caja #'.$caja->id.' para devolver C$ '.number_format($neto['nio'], 2).'. No se rechazó la venta.');
        }

        foreach (['NIO' => $neto['nio'], 'USD' => $neto['usd']] as $moneda => $monto) {
            if ($monto == 0) {
                continue;
            }
            if ($moneda === 'USD') {
                $divisas = new DivisaService;
                try {
                    $monto > 0
                        ? $divisas->egresarDivisas('USD', 'App\Models\SesionCaja', (int) $caja->id, $monto, $neto['usd_valor_nio'] / $monto)
                        : $divisas->ingresarDivisas('USD', 'App\Models\SesionCaja', (int) $caja->id, abs($monto), $neto['usd_valor_nio'] / $monto);
                } catch (ContabilidadException $e) {
                    throw $e;
                } catch (\Exception $e) {
                    throw new ContabilidadException('No hay suficientes dólares en la caja #'.$caja->id.' para devolver US$ '.number_format($monto, 2).'. No se rechazó la venta.');
                }
            }
            MovimientoCaja::create([
                'sesion_caja_id' => $caja->id, 'moneda' => $moneda, 'sentido' => $monto > 0 ? MovimientoCaja::SALIDA : MovimientoCaja::ENTRADA,
                'monto' => abs($monto), 'tasa' => $moneda === 'USD' ? round($neto['usd_valor_nio'] / $monto, 6) : null,
                'tipo' => 'devolucion_rechazo', 'documento_tipo' => 'venta', 'documento_id' => $venta->id,
                'user_id' => $usuarioId, 'descripcion' => 'Devolución del efectivo de la factura retenida #'.$venta->id.' rechazada', 'fecha' => now(),
            ]);
        }

        return ['caja_id' => (int) $caja->id, 'nio' => $neto['nio'], 'usd' => $neto['usd'], 'caja_original_id' => (int) $original->id];
    }

    /**
     * APRUEBA una compra retenida (delegado en CompraService, dueño de la
     * transacción): inventario, lotes FIFO, kárdex, CxP y asiento COM-*.
     */
    public function aprobarCompra(int $facturaId, ?int $aprobadorId = null, array $origenDatos = []): FacturaCompra
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        return app(CompraService::class)->aprobarFactura($facturaId, $aprobadorId ?? auth()->id(), $origenDatos);
    }

    /**
     * RECHAZA una compra retenida (delegado en CompraService).
     */
    public function rechazarCompra(int $facturaId, string $motivo, ?int $aprobadorId = null): FacturaCompra
    {
        return app(CompraService::class)->rechazarFactura($facturaId, $motivo, $aprobadorId ?? auth()->id());
    }
}
