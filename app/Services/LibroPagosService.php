<?php

namespace App\Services;

use App\Models\Pago;
use App\Models\SesionCaja;
use App\Models\Venta;

/**
 * LIBRO DE PAGOS (pagos mixtos, vuelto multimoneda y divisas físicas).
 *
 * Extraído de VentaController para que el flujo normal del POS, el cobro de
 * facturas a crédito y la APROBACIÓN de ventas retenidas compartan una única
 * implementación (§5.4 de AGENTS.md):
 *  - Los importes de 'pagos' son SIEMPRE en moneda base NIO (valor_nio).
 *  - El vuelto es una línea tipo 'vuelto' con valor_nio EXACTO.
 *  - Los pagos en USD en efectivo ingresan al inventario de divisas y el
 *    vuelto en USD egresa con validación de saldo físico (DivisaService).
 *
 * La bóveda que recibe/mueve las divisas se resuelve así: la sesión explícita
 * si se indica (aprobaciones usan el turno del cajero que registró la venta);
 * en su defecto, el turno abierto del usuario autenticado.
 */
class LibroPagosService
{
    /**
     * Registra el libro de pagos de una venta y mueve las divisas físicas.
     *
     * @param  array  $pagosRaw  [['metodo','moneda','monto','tasa'], ...]
     * @param  string|null  $changeCurrency  Moneda del vuelto ('nio'|'usd')
     * @param  SesionCaja|null  $cajaDivisas  Turno destino de los movimientos de divisas
     * @return array Líneas insertadas en el libro de pagos
     */
    public function registrar(Venta $venta, float $total, array $pagosRaw, float $tasaReferencia, ?string $changeCurrency = null, ?SesionCaja $cajaDivisas = null, bool $efectivoYaArqueado = false): array
    {
        // CAJ-03: una venta retenida aprobada DESPUÉS de cerrar su caja. Su efectivo ya se contó en ese arqueo (línea de
        // retenidas) y sus dólares pasaron a la caja en el cierre: los pagos se ligan a esa sesión cerrada y no se mueve
        // nada físico otra vez.
        if ($efectivoYaArqueado) {
            if (! $cajaDivisas || $cajaDivisas->estado === 'abierta' || $venta->getRawOriginal('cash_refund_version') !== null) {
                throw new \LogicException('Solo una venta retenida de una caja ya cerrada se registra sin mover efectivo.');
            }
            $lineas = $this->lineas($total, $pagosRaw, $tasaReferencia, $changeCurrency);
            // Fase 2a: el efectivo ya se contó, pero el cobro bancario nunca se registró (la venta estaba retenida).
            $bancos = app(CobroBancarioService::class)->cuentasParaLineas($lineas);
            foreach ($lineas as $i => $pp) {
                $pago = Pago::create(['venta_id' => $venta->id, 'sesion_caja_id' => $cajaDivisas->id]
                    + (isset($bancos[$i]) ? ['cuenta_bancaria_id' => $bancos[$i]->id] : []) + $pp);
                if (isset($bancos[$i])) {
                    app(CobroBancarioService::class)->registrarEntrada($pago, $bancos[$i], $venta);
                }
            }

            return $lineas;
        }

        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Sale);
        if (app(CashDemoBoundary::class)->active() && (int) $venta->getRawOriginal('cash_refund_version') !== 1) CashDemoBoundary::rejectLegacy();
        // Fase 2a: las líneas de tarjeta o transferencia entran a la cuenta bancaria asignada a su método y moneda (sin
        // asignación se rechaza). Los bancos se bloquean ANTES que la caja, en el mismo orden que BancoController.
        $pagosAInsertar = $this->lineas($total, $pagosRaw, $tasaReferencia, $changeCurrency);
        $bancos = app(CobroBancarioService::class)->cuentasParaLineas($pagosAInsertar);
        $refundSession = null;
        if ($venta->getRawOriginal('cash_refund_version') !== null) {
            app(CashRefundGate::class)->assertAvailable();
            $refundSession = app(CashRefundFunds::class)->lock((int) $venta->getRawOriginal('refund_cash_session_id'), [auth()->id(), $venta->cashier_id]);
            if ($refundSession->estado !== 'abierta' || (int) $refundSession->user_id !== (int) $venta->cashier_id || (int) auth()->id() !== (int) $refundSession->user_id || ($cajaDivisas && $cajaDivisas->id !== $refundSession->id)) throw new \App\Exceptions\ContabilidadException('La sesión de cobro prospectivo no es compatible.');
            if ($changeCurrency !== null && $changeCurrency !== 'nio') throw new \App\Exceptions\ContabilidadException('Reembolso inicial solo admite vuelto NIO.');
            foreach ($pagosRaw as $p) if ($p['metodo'] !== 'efectivo' || $p['moneda'] !== 'nio') throw new \App\Exceptions\ContabilidadException('El cobro prospectivo debe ser íntegramente efectivo NIO.');
        } else {
            $active = $cajaDivisas ?? SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->first();
            if ($active) {
                CashRefundFunds::rejectLegacy($active);
                // Arqueo ligado: la sesión que recibe el efectivo se bloquea (el cierre toma el mismo candado), así un
                // cobro concurrente con el cierre espera y queda dentro del arqueo, o llega tarde y se rechaza.
                $active = SesionCaja::whereKey($active->id)->lockForUpdate()->first();
            }
        }
        $sesionCobro = $refundSession ? null : ($active ?? null);

        // Todo efectivo (cobro o vuelto, NIO o USD) entra o sale de una caja abierta: sin ella no hay a qué sesión ligarlo.
        $hayEfectivo = collect($pagosAInsertar)->contains(fn ($pp) => $pp['metodo'] === 'efectivo');
        if (! $refundSession && $hayEfectivo && (! $sesionCobro || $sesionCobro->estado !== 'abierta')) {
            throw new \App\Exceptions\ContabilidadException(
                'El cobro en efectivo exige una caja abierta. Abre tu turno de caja antes de registrar el cobro.'
            );
        }

        foreach ($pagosAInsertar as $i => $pp) {
            $pago = Pago::create(['venta_id' => $venta->id]
                + ($refundSession ? ['cash_session_id' => $refundSession->id] : [])
                + ($sesionCobro ? ['sesion_caja_id' => $sesionCobro->id] : [])
                + (isset($bancos[$i]) ? ['cuenta_bancaria_id' => $bancos[$i]->id] : [])
                + $pp);
            if (isset($bancos[$i])) {
                app(CobroBancarioService::class)->registrarEntrada($pago, $bancos[$i], $venta);
            }
        }
        if ($refundSession) {
            $rows = Pago::where('venta_id', $venta->id)->orderBy('id')->lockForUpdate()->get();
            \App\Support\CashRefundMath::payments($rows->map(fn ($p) => $p->getAttributes())->all(), (int) $venta->id, (int) $refundSession->id, \App\Support\CashRefundMath::cents($venta->getRawOriginal('total')));
        }

        // Multimoneda: los pagos en USD en efectivo aumentan el inventario físico
        // de dólares y el vuelto entregado en USD lo reduce (primero entra, luego sale).
        $cajaActiva = $refundSession ? ($cajaDivisas
            ?? SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->first()) : $sesionCobro;
        $divisaService = new DivisaService;

        foreach ($pagosAInsertar as $pp) {
            if ($pp['moneda'] !== 'usd' || $pp['metodo'] !== 'efectivo' || !$cajaActiva) {
                continue;
            }

            try {
                if ($pp['tipo'] === 'pago') {
                    $divisaService->ingresarDivisas(
                        'USD',
                        'App\Models\SesionCaja',
                        $cajaActiva->id,
                        (float) $pp['monto'],
                        (float) $pp['tasa']
                    );
                } else {
                    // Vuelto en USD: valida saldo físico disponible en la caja
                    $divisaService->egresarDivisas(
                        'USD',
                        'App\Models\SesionCaja',
                        $cajaActiva->id,
                        (float) $pp['monto'],
                        (float) $pp['tasa']
                    );
                }
            } catch (\Exception $e) {
                throw new \App\Exceptions\ContabilidadException(
                    'No hay suficientes dólares físicos en caja para entregar el vuelto en USD. '.
                    'Entrega el vuelto en córdobas o registra el ingreso de divisas primero.'
                );
            }
        }

        return $pagosAInsertar;
    }

    /**
     * Líneas del libro de pagos de un cobro (pagos y vuelto), sin efectos. Lo usan el registro y el arqueo, que con
     * ellas calcula el efectivo de las ventas retenidas (CAJ-03) igual que se registrará al aprobarlas.
     *
     * @return array<int, array{metodo: string, moneda: string, monto: float, tasa: float, valor_nio: float, tipo: string}>
     */
    public function lineas(float $total, array $pagosRaw, float $tasaReferencia, ?string $changeCurrency = null): array
    {
        $totalRecibidoNio = 0;
        $lineas = [];

        foreach ($pagosRaw as $p) {
            $moneda = $p['moneda'];
            $tasa = (float) $p['tasa'];
            $monto = (float) $p['monto'];

            // Legacy: un único pago sin monto -> se cubre el total
            if ($monto <= 0) {
                $monto = $total;
            }

            $valorNio = $moneda === 'usd' ? round($monto * $tasa, 2) : round($monto, 2);
            $totalRecibidoNio += $valorNio;

            $lineas[] = [
                'metodo' => $p['metodo'],
                'moneda' => $moneda,
                'monto' => $monto,
                'tasa' => $tasa,
                'valor_nio' => $valorNio,
                'tipo' => 'pago',
            ];
        }

        // Candado de cobertura: el cobro debe cubrir el total (el vuelto parte del exceso)
        $faltante = round($total - $totalRecibidoNio, 2);
        if ($faltante > 0) {
            throw new \App\Exceptions\ContabilidadException(
                'Los pagos registrados no cubren el total de la factura. Faltan C$ '.number_format($faltante, 2).'.'
            );
        }

        // Vuelto multimoneda: si el cliente pagó de más, se devuelve en efectivo
        // en la moneda solicitada (valor_nio exacto para que el asiento cuadre)
        $vueltoNio = round(max(0, $totalRecibidoNio - $total), 2);
        if ($vueltoNio > 0) {
            $monedaVuelto = $changeCurrency === 'usd' ? 'usd' : 'nio';
            $tasaVuelto = $tasaReferencia > 1 ? $tasaReferencia : 1;

            $lineas[] = [
                'metodo' => 'efectivo',
                'moneda' => $monedaVuelto,
                'monto' => $monedaVuelto === 'usd' ? round($vueltoNio / $tasaVuelto, 2) : $vueltoNio,
                'tasa' => $tasaVuelto,
                'valor_nio' => $vueltoNio,
                'tipo' => 'vuelto',
            ];
        }

        return $lineas;
    }

    /**
     * Efectivo neto que deja un cobro en la caja, por moneda: pagos en efectivo menos vuelto. En USD también su valor
     * en córdobas a la tasa de cada línea (para llevar los dólares al costo con que se recibieron).
     *
     * @return array{nio: float, usd: float, usd_valor_nio: float}
     */
    public static function efectivoNeto(array $lineas): array
    {
        $neto = ['nio' => 0.0, 'usd' => 0.0, 'usd_valor_nio' => 0.0];
        foreach ($lineas as $l) {
            if ($l['metodo'] !== 'efectivo') {
                continue;
            }
            $signo = $l['tipo'] === 'vuelto' ? -1 : 1;
            if ($l['moneda'] === 'usd') {
                $neto['usd'] += $signo * (float) $l['monto'];
                $neto['usd_valor_nio'] += $signo * (float) $l['valor_nio'];
            } else {
                $neto['nio'] += $signo * (float) $l['monto'];
            }
        }

        return array_map(fn ($v) => round($v, 2), $neto);
    }
}
