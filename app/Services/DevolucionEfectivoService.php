<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\Pago;
use App\Models\SesionCaja;
use App\Models\Venta;
use App\Support\OrigenSalida;

/**
 * DEVOLUCIÓN EN EFECTIVO POR ANULACIÓN DE UNA VENTA PAGADA (fase 3 del arqueo, commit 16).
 *
 * El efectivo en córdobas que cobró la venta (pagos menos vueltos, por caja donde se cobró) vuelve al cliente:
 *  - si esa caja sigue abierta, sale de ella misma: anular la venta ya retira su cobro del esperado (EfectivoTurnoService
 *    excluye las ventas anuladas), así que no se escribe ningún movimiento; solo se exige que la caja tenga ese efectivo;
 *  - si esa caja ya cerró (su efectivo se contó y pasó al turno siguiente) o el cobro es anterior a la ligadura por caja,
 *    sale de una caja abierta: la que elige quien anula o, por defecto, la del cajero original o la de quien anula, como
 *    una salida `devolucion_anulacion` en movimientos_caja, con fondos.
 * Sin caja abierta o sin fondos, la anulación se rechaza completa. Las cajas se bloquean antes que el inventario (mismo
 * orden que una compra de contado). Los dólares siguen el flujo de divisas de la anulación (saldos_moneda).
 */
class DevolucionEfectivoService
{
    public function __construct(private FondosService $fondos, private OrigenFondosService $origenes) {}

    /**
     * Calcula, bloquea y valida la devolución en córdobas. No escribe nada.
     *
     * @return array<int, array{caja: SesionCaja, monto: float, misma: bool, caja_cobro: ?int}>
     */
    public function prepararNio(Venta $venta, ?int $cajaElegidaId): array
    {
        $netos = [];
        foreach (Pago::where('venta_id', $venta->id)->where('metodo', 'efectivo')->where('moneda', 'nio')->orderBy('id')->get() as $p) {
            $clave = (int) $p->sesion_caja_id;
            $netos[$clave] = round(($netos[$clave] ?? 0) + ($p->tipo === 'vuelto' ? -1 : 1) * (float) $p->valor_nio, 2);
        }
        $netos = array_filter($netos, fn ($monto) => $monto > 0);
        if ($netos === []) {
            return [];
        }

        $plan = [];
        $destino = null;
        foreach ($netos as $cajaCobro => $monto) {
            $original = $cajaCobro ? SesionCaja::find($cajaCobro) : null;
            if ($original && $original->estado === 'abierta' && ! $original->esCalculoAnterior()) {
                $plan[] = ['caja_id' => (int) $original->id, 'monto' => $monto, 'misma' => true, 'caja_cobro' => (int) $cajaCobro];

                continue;
            }
            $destino ??= $cajaElegidaId
                ?: SesionCaja::where('user_id', $venta->cashier_id)->where('estado', 'abierta')->value('id')
                ?: SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id');
            if (! $destino) {
                throw new ContabilidadException('La caja donde se cobró la factura #'.$venta->id.' ya cerró y su efectivo pasó al turno siguiente. '
                    .'Elija una caja abierta de donde devolver C$ '.number_format($monto, 2).' al cliente. No se anuló la factura.');
            }
            $plan[] = ['caja_id' => (int) $destino, 'monto' => $monto, 'misma' => false, 'caja_cobro' => $cajaCobro ?: null];
        }

        $ids = array_values(array_unique(array_column($plan, 'caja_id')));
        try {
            $cajas = $this->fondos->bloquearCajas($ids);
        } catch (ContabilidadException $e) {
            throw new ContabilidadException($e->getMessage().' No se anuló la factura.');
        } catch (\Exception $e) {
            throw new ContabilidadException($e->getMessage().' No se anuló la factura.');
        }

        $porCaja = [];
        foreach ($plan as $i => $fila) {
            $plan[$i]['caja'] = $cajas[$fila['caja_id']];
            $porCaja[$fila['caja_id']] = round(($porCaja[$fila['caja_id']] ?? 0) + $fila['monto'], 2);
        }
        foreach ($porCaja as $cajaId => $total) {
            $disponible = $this->origenes->disponible(new OrigenSalida(OrigenSalida::CAJA, $cajas[$cajaId], null, 'NIO'));
            if ($total > $disponible) {
                throw new ContabilidadException('Efectivo insuficiente en la caja #'.$cajaId.' para devolver C$ '.number_format($total, 2)
                    .' al cliente: disponible C$ '.number_format($disponible, 2).'. No se anuló la factura.');
            }
        }

        return $plan;
    }

    /**
     * Registra las salidas de las devoluciones que no salen de la misma caja del cobro. Se llama después de la reversión
     * contable, en la misma transacción.
     *
     * @return array<int, array{caja_id: int, monto: float, misma_caja: bool}>
     */
    public function ejecutarNio(Venta $venta, array $plan, ?int $asientoId): array
    {
        $hechos = [];
        foreach ($plan as $fila) {
            if (! $fila['misma']) {
                $this->origenes->registrarSalida(new OrigenSalida(OrigenSalida::CAJA, $fila['caja'], null, 'NIO'), $fila['monto'],
                    'devolucion_anulacion', 'venta', (int) $venta->id, $asientoId,
                    'Devolución en efectivo por anulación de la factura #'.$venta->id.($fila['caja_cobro'] ? ' (cobrada en la caja #'.$fila['caja_cobro'].')' : ''));
            }
            $hechos[] = ['caja_id' => (int) $fila['caja_id'], 'monto' => (float) $fila['monto'], 'misma_caja' => (bool) $fila['misma']];
        }

        return $hechos;
    }
}
