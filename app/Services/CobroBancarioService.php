<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\AsientoContable;
use App\Models\CuentaBancaria;
use App\Models\MetodoPagoCuenta;
use App\Models\MovimientoBancario;
use App\Models\Pago;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;

/**
 * Fase 2a (2026-12-23): cobros con tarjeta o transferencia contra la cuenta bancaria REAL.
 *
 *  - La cuenta sale de metodo_pago_cuentas (método + moneda); sin asignación el cobro se rechaza (MetodoPagoCuenta).
 *  - La entrada sube saldo_actual en la moneda de la cuenta y crea un MovimientoBancario `deposito` por línea del libro
 *    de pagos (modulo_origen `pagos`, referencia = id del pago). La tarjeta entra por el total: la comisión del
 *    adquirente se registra después como cargo bancario (BancoController::registrarCargo, asiento CBA-*).
 *  - La anulación devuelve desde la misma cuenta con un MovimientoBancario `retiro` y se rechaza si la cuenta no tiene
 *    fondos (toda salida se rechaza sin fondos).
 *  - El asiento (ING, COB o su REV) se liga al movimiento con ligarAsiento().
 *
 * Los candados bancarios se toman antes que el de la caja (mismo orden que BancoController) y siempre dentro de la
 * transacción del llamador.
 */
class CobroBancarioService
{
    /** Rechaza el cobro si alguna línea bancaria no tiene cuenta asignada válida (sin efectos; para retener una venta). */
    public static function exigirCuentas(array $pagosRaw): void
    {
        foreach ($pagosRaw as $p) {
            if (MetodoPagoCuenta::esBancario($p['metodo'] ?? null)) {
                MetodoPagoCuenta::cuentaPara((string) $p['metodo'], (string) ($p['moneda'] ?? 'nio'));
            }
        }
    }

    /**
     * Cuentas bancarias de las líneas de un cobro, ya bloqueadas, por índice de línea.
     *
     * @param  array<int, array{metodo: string, moneda: string}>  $lineas
     * @return array<int, CuentaBancaria>
     */
    public function cuentasParaLineas(array $lineas): array
    {
        $ids = [];
        foreach ($lineas as $i => $l) {
            if (MetodoPagoCuenta::esBancario($l['metodo'] ?? null)) {
                $ids[$i] = (int) MetodoPagoCuenta::cuentaPara($l['metodo'], $l['moneda'])->id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $bloqueadas = app(BankBalanceService::class)->lockAccounts(array_values(array_unique($ids)));

        return array_map(fn (int $id) => $bloqueadas->get($id), $ids);
    }

    /** Entrada del cobro al banco: saldo + MovimientoBancario `deposito` por el monto de la línea, en su moneda. */
    public function registrarEntrada(Pago $pago, CuentaBancaria $cuenta, Venta $venta): MovimientoBancario
    {
        $this->exigirTransaccion();
        $monto = round((float) $pago->monto, 2);
        $movimiento = MovimientoBancario::create([
            'cuenta_bancaria_id' => $cuenta->id,
            'moneda_id' => $cuenta->moneda_id,
            'tipo' => 'deposito',
            'monto' => $monto,
            'fecha' => now()->toDateString(),
            'concepto' => 'Cobro '.strtoupper($pago->metodo).' ('.strtoupper($pago->moneda).') factura #'.$venta->id,
            'modulo_origen' => 'pagos',
            'referencia_id' => $pago->id,
            'estado_conciliacion' => 'pendiente',
        ]);
        $cuenta->saldo_actual = round((float) $cuenta->saldo_actual + $monto, 2);
        $cuenta->save();

        return $movimiento;
    }

    /** Liga el asiento que contabilizó la línea (ING, COB) a su movimiento de entrada. */
    public function ligarAsiento(Pago $pago, int $asientoId): void
    {
        MovimientoBancario::where('modulo_origen', 'pagos')->where('referencia_id', $pago->id)->where('tipo', 'deposito')
            ->whereNull('asiento_contable_id')->update(['asiento_contable_id' => $asientoId]);
    }

    /**
     * Anulación: cada cobro bancario de la venta sale de la misma cuenta que lo recibió. Se rechaza si la cuenta no tiene
     * fondos para devolverlo. Los cobros anteriores a la fase 2a (sin cuenta bancaria) nunca movieron un banco y no
     * mueven nada aquí. Llamar después de reversarVenta(): el retiro se liga al asiento REV- del asiento original.
     *
     * @return array<int, array{pago_id: int, cuenta_bancaria_id: int, monto: string, movimiento_bancario_id: int}>
     */
    public function devolverPorAnulacion(Venta $venta, string $motivo): array
    {
        $this->exigirTransaccion();
        $pagos = Pago::where('venta_id', $venta->id)->where('tipo', 'pago')->whereNotNull('cuenta_bancaria_id')->orderBy('id')->get();
        if ($pagos->isEmpty()) {
            return [];
        }
        $cuentas = app(BankBalanceService::class)->lockAccounts($pagos->pluck('cuenta_bancaria_id')->map(fn ($v) => (int) $v)->unique()->values()->all());

        $porCuenta = [];
        foreach ($pagos as $pago) {
            $porCuenta[(int) $pago->cuenta_bancaria_id] = round(($porCuenta[(int) $pago->cuenta_bancaria_id] ?? 0) + (float) $pago->monto, 2);
        }
        foreach ($porCuenta as $cuentaId => $monto) {
            $cuenta = $cuentas->get($cuentaId);
            if (round((float) $cuenta->saldo_actual, 2) < $monto) {
                throw new ContabilidadException(
                    'La cuenta bancaria '.$cuenta->etiqueta().' no tiene fondos para devolver '.($cuenta->esEnDolares() ? 'US$ ' : 'C$ ')
                    .number_format($monto, 2).' de la factura #'.$venta->id.' (saldo: '.number_format((float) $cuenta->saldo_actual, 2)
                    .'). No se anuló la venta.'
                );
            }
        }

        $hechas = [];
        foreach ($pagos as $pago) {
            $cuenta = $cuentas->get((int) $pago->cuenta_bancaria_id);
            $monto = round((float) $pago->monto, 2);
            $entrada = MovimientoBancario::where('modulo_origen', 'pagos')->where('referencia_id', $pago->id)->where('tipo', 'deposito')->first();
            $original = $entrada?->asiento_contable_id ? AsientoContable::find($entrada->asiento_contable_id) : null;
            $reversa = $original ? AsientoContable::where('numero_asiento', 'REV-'.$original->numero_asiento)->value('id') : null;

            $movimiento = MovimientoBancario::create([
                'cuenta_bancaria_id' => $cuenta->id,
                'moneda_id' => $cuenta->moneda_id,
                'tipo' => 'retiro',
                'monto' => $monto,
                'fecha' => now()->toDateString(),
                'concepto' => 'Devolución por anulación de la factura #'.$venta->id.': '.mb_substr($motivo, 0, 120),
                'modulo_origen' => 'pagos',
                'referencia_id' => $pago->id,
                'estado_conciliacion' => 'pendiente',
                'asiento_contable_id' => $reversa,
            ]);
            $cuenta->saldo_actual = round((float) $cuenta->saldo_actual - $monto, 2);
            $cuenta->save();

            $hechas[] = [
                'pago_id' => (int) $pago->id, 'cuenta_bancaria_id' => (int) $cuenta->id,
                'monto' => number_format($monto, 2, '.', ''), 'movimiento_bancario_id' => (int) $movimiento->id,
            ];
        }

        return $hechas;
    }

    private function exigirTransaccion(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Un movimiento bancario de un cobro se registra dentro de la transacción de la venta.');
        }
    }
}
