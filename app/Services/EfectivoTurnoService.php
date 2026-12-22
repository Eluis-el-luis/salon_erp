<?php

namespace App\Services;

use App\Models\Moneda;
use App\Models\MovimientoCaja;
use App\Models\OperacionCambio;
use App\Models\Pago;
use App\Models\SaldoMoneda;
use App\Models\SesionCaja;
use App\Models\Transferencia;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;

/**
 * EFECTIVO DEL TURNO: el único cálculo del efectivo que debe haber en una caja (CAJ-02). Lo usan el arqueo (pantalla y
 * cierre) y la validación de fondos de toda salida (FondosService), para que el cierre y la salida nunca discrepen.
 *
 * Sesión con el cálculo actual (calculo_version = 2):
 *   NIO = apertura
 *       + cobros en efectivo NIO de la sesión menos sus vueltos NIO (pagos.sesion_caja_id; sin ventas anuladas)
 *       + transferencias NIO recibidas − transferencias NIO enviadas (monto + comisión: la comisión sale del origen)
 *       + córdobas recibidos por ventas de USD − córdobas entregados por compras de USD (mesa de cambio)
 *       + entradas − salidas de movimientos_caja en NIO
 *   USD = saldo físico de dólares de la sesión (saldos_moneda): todo movimiento de USD ya pasa por DivisaService.
 *
 * Sesión anterior al cambio (calculo_version = 1): la fórmula que usaba FondosService (apertura + ventas en efectivo del
 * cajero desde la apertura − depósitos y transferencias enviadas − compras de USD), ahora también en el cierre.
 */
class EfectivoTurnoService
{
    /** Tipos con que se guarda la sesión en las tablas polimórficas (el heredado se conserva por compatibilidad). */
    public const TIPOS_SESION = ['App\Models\SesionCaja', 'App\Models\CashSession'];

    /** Bloquea la sesión antes de leer su efectivo; todo llamador que luego mueva dinero debe estar en una transacción. */
    public function bloquear(int $sesionId): SesionCaja
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('El efectivo de una caja se bloquea dentro de una transacción.');
        }

        return SesionCaja::whereKey($sesionId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Posición de la caja: esperado NIO y USD y su desglose por concepto.
     *
     * @return array{nio: float, usd: float, desglose: array<string, float>, version: int}
     */
    public function posicion(SesionCaja $sesion): array
    {
        $desglose = $sesion->esCalculoAnterior() ? $this->desgloseAnterior($sesion) : $this->desgloseActual($sesion);

        return [
            'nio' => round(array_sum($desglose), 2),
            'usd' => $this->usdFisico($sesion),
            'desglose' => $desglose,
            'version' => $sesion->esCalculoAnterior() ? SesionCaja::CALCULO_ANTERIOR : SesionCaja::CALCULO_ACTUAL,
        ];
    }

    public function esperadoNio(SesionCaja $sesion): float
    {
        return $this->posicion($sesion)['nio'];
    }

    /** @return array<string, float> */
    protected function desgloseActual(SesionCaja $sesion): array
    {
        $cobros = (float) Pago::query()
            ->join('sales', 'sales.id', '=', 'pagos.venta_id')
            ->where('pagos.sesion_caja_id', $sesion->id)
            ->where('pagos.metodo', 'efectivo')
            ->where('pagos.moneda', 'nio')
            ->where('sales.status', '!=', Venta::ESTADO_ANULADA)
            ->selectRaw("COALESCE(SUM(CASE WHEN pagos.tipo = 'pago' THEN pagos.valor_nio ELSE -pagos.valor_nio END), 0) as neto")
            ->value('neto');

        $movimientos = (float) MovimientoCaja::where('sesion_caja_id', $sesion->id)->where('moneda', 'NIO')
            ->selectRaw("COALESCE(SUM(CASE WHEN sentido = 'entrada' THEN monto ELSE -monto END), 0) as neto")
            ->value('neto');

        return [
            'apertura' => round((float) $sesion->monto_apertura, 2),
            'cobros_efectivo' => round($cobros, 2),
            'transferencias_recibidas' => $this->transferenciasNio($sesion, 'destino'),
            'transferencias_enviadas' => -$this->transferenciasNio($sesion, 'origen'),
            'cambio_ventas_usd' => $this->cambioNio($sesion, 'venta'),
            'cambio_compras_usd' => -$this->cambioNio($sesion, 'compra'),
            'otros_movimientos' => round($movimientos, 2),
        ];
    }

    /** @return array<string, float> */
    protected function desgloseAnterior(SesionCaja $sesion): array
    {
        $ventas = Venta::efectivoNioNeto(
            Venta::where('status', Venta::ESTADO_PAGADA)
                ->where('cashier_id', $sesion->user_id)
                ->where('created_at', '>=', $sesion->fecha_apertura)
        );

        return [
            'apertura' => round((float) $sesion->monto_apertura, 2),
            'cobros_efectivo' => round($ventas, 2),
            'transferencias_enviadas' => -$this->transferenciasNio($sesion, 'origen'),
            'cambio_compras_usd' => -$this->cambioNio($sesion, 'compra'),
        ];
    }

    /** Transferencias en córdobas de la sesión: recibidas (monto) o enviadas (monto + comisión). */
    protected function transferenciasNio(SesionCaja $sesion, string $lado): float
    {
        $nio = $this->monedaId('NIO');
        $suma = $lado === 'origen' ? 'monto + comision' : 'monto';

        return round((float) Transferencia::whereIn($lado.'_tipo', self::TIPOS_SESION)
            ->where($lado.'_id', $sesion->id)
            ->where('estado', 'completada')
            ->where(fn ($q) => $q->whereNull('moneda_id')->when($nio, fn ($q) => $q->orWhere('moneda_id', $nio)))
            ->sum(DB::raw($suma)), 2);
    }

    /**
     * Córdobas de la mesa de cambio. Compra de USD: la caja que entrega (origen_pago) paga monto_destino en NIO.
     * Venta de USD: la caja que recibe (destino_pago) cobra monto_origen en NIO.
     */
    protected function cambioNio(SesionCaja $sesion, string $tipo): float
    {
        [$lado, $columna] = $tipo === 'compra' ? ['origen_pago', 'monto_destino'] : ['destino_pago', 'monto_origen'];

        return round((float) OperacionCambio::where('tipo', $tipo)
            ->whereIn($lado.'_tipo', self::TIPOS_SESION)
            ->where($lado.'_id', $sesion->id)
            ->where('estado', 'completada')
            ->sum($columna), 2);
    }

    protected function usdFisico(SesionCaja $sesion): float
    {
        $usd = $this->monedaId('USD');
        if (! $usd) {
            return 0.0;
        }

        return round((float) SaldoMoneda::where('moneda_id', $usd)
            ->whereIn('ubicacion_tipo', self::TIPOS_SESION)
            ->where('ubicacion_id', $sesion->id)
            ->sum('saldo_actual'), 2);
    }

    protected function monedaId(string $codigo): ?int
    {
        return Moneda::where('codigo', $codigo)->value('id');
    }
}
