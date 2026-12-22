<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\Moneda;
use App\Models\SaldoMoneda;
use App\Models\SesionCaja;
use App\Models\TipoCambio;
use Illuminate\Support\Facades\DB;

/**
 * Arqueo por moneda (CAJ-01, 07, 09, 15 y decisión 6): qué cierre hereda una apertura, cuántos dólares trae y cómo se
 * llevan los dólares de la caja al conteo. El efectivo esperado lo calcula EfectivoTurnoService; aquí solo se mueve.
 * Todo se llama dentro de la transacción del controlador (abrir o cerrar), que es la dueña del commit.
 */
class ArqueoCajaService
{
    public const UBICACION = 'App\Models\SesionCaja';

    /**
     * Cierre que recibe una apertura: el último cierre ordinario, bloqueado, si nadie lo heredó todavía. Un cierre ya
     * heredado no se vuelve a entregar (el índice único de hereda_de_sesion_id lo garantiza también en concurrencia).
     */
    public function cierrePorHeredar(): ?SesionCaja
    {
        $this->exigirTransaccion();
        $ultima = SesionCaja::ultimaCerradaTradicional();
        if (! $ultima) {
            return null;
        }
        $ultima = SesionCaja::whereKey($ultima->id)->lockForUpdate()->first();

        return SesionCaja::where('hereda_de_sesion_id', $ultima->id)->exists() ? null : $ultima;
    }

    /** Fila de dólares de una caja, bloqueada (null si la caja nunca tuvo dólares). */
    public function saldoUsd(SesionCaja $sesion): ?SaldoMoneda
    {
        $this->exigirTransaccion();
        $usd = Moneda::where('codigo', 'USD')->value('id');

        return $usd ? SaldoMoneda::where('moneda_id', $usd)
            ->whereIn('ubicacion_tipo', EfectivoTurnoService::TIPOS_SESION)
            ->where('ubicacion_id', $sesion->id)
            ->lockForUpdate()
            ->first() : null;
    }

    /** Costo con que se valoran dólares que aparecen en un conteo: el costo de la caja o, si no tiene, la tasa oficial. */
    public function tasaValoracion(float $costo): float
    {
        if ($costo > 0) {
            return $costo;
        }
        $oficial = TipoCambio::oficialUsdDelDia();
        if (! $oficial || (float) $oficial->tasa_venta <= 0) {
            throw new ContabilidadException('Registra la tasa oficial del día: hace falta para valorar los dólares contados en la caja.');
        }

        return (float) $oficial->tasa_venta;
    }

    /**
     * Apertura: los dólares del cierre heredado salen de esa caja a su costo y entran a la nueva tal como se contaron.
     * Devuelve el ajuste en córdobas (contado − heredado, al costo) que va al ARQ-AP.
     */
    public function recibirUsd(?SesionCaja $origen, ?SaldoMoneda $usdOrigen, SesionCaja $nueva, float $contadoUsd): float
    {
        $divisas = new DivisaService;
        $heredado = $usdOrigen ? round((float) $usdOrigen->saldo_actual, 2) : 0.0;
        $costo = $usdOrigen ? (float) $usdOrigen->costo_promedio_ponderado : 0.0;

        if ($origen && $heredado > 0) {
            $divisas->egresarDivisas('USD', $usdOrigen->ubicacion_tipo, (int) $origen->id, $heredado, $costo);
        }
        $entrada = 0.0;
        if ($contadoUsd > 0) {
            $tasa = $this->tasaValoracion($costo);
            $divisas->ingresarDivisas('USD', self::UBICACION, (int) $nueva->id, $contadoUsd, $tasa);
            $entrada = round($contadoUsd * $tasa, 2);
        }

        return round($entrada - round($heredado * $costo, 2), 2);
    }

    /**
     * Cierre: lleva los dólares de la caja a lo contado. Faltante sale al costo promedio; sobrante entra al costo de la
     * caja (o a la tasa oficial si no tenía dólares). Devuelve el ajuste en córdobas con signo y el costo final.
     *
     * @return array{ajuste_nio: float, costo: float}
     */
    public function ajustarUsdAlConteo(SesionCaja $sesion, float $diferenciaUsd): array
    {
        $fila = $this->saldoUsd($sesion);
        $costo = $fila ? (float) $fila->costo_promedio_ponderado : 0.0;
        $ajuste = 0.0;

        if ($diferenciaUsd < 0) {
            (new DivisaService)->egresarDivisas('USD', $fila->ubicacion_tipo, (int) $sesion->id, abs($diferenciaUsd), $costo);
            $ajuste = -round(abs($diferenciaUsd) * $costo, 2);
        } elseif ($diferenciaUsd > 0) {
            $tasa = $this->tasaValoracion($costo);
            (new DivisaService)->ingresarDivisas('USD', $fila?->ubicacion_tipo ?? self::UBICACION, (int) $sesion->id, $diferenciaUsd, $tasa);
            $ajuste = round($diferenciaUsd * $tasa, 2);
        }
        $fila = $this->saldoUsd($sesion);

        return ['ajuste_nio' => $ajuste, 'costo' => $fila ? (float) $fila->costo_promedio_ponderado : 0.0];
    }

    /**
     * CAJ-03: al cerrar, el efectivo neto en dólares de las ventas retenidas pasa al saldo físico de la caja (está en el
     * cajón y se entrega al turno siguiente). Entra a la tasa con que se cobró; un neto negativo (vuelto en dólares
     * mayor que lo cobrado en dólares) sale al costo promedio.
     */
    public function llevarUsdRetenido(SesionCaja $sesion, float $usd, float $valorNio): void
    {
        if ($usd == 0) {
            return;
        }
        $divisas = new DivisaService;
        if ($usd > 0) {
            $divisas->ingresarDivisas('USD', self::UBICACION, (int) $sesion->id, $usd, round($valorNio / $usd, 6));
        } else {
            $fila = $this->saldoUsd($sesion);
            $divisas->egresarDivisas('USD', $fila?->ubicacion_tipo ?? self::UBICACION, (int) $sesion->id, abs($usd), (float) ($fila?->costo_promedio_ponderado ?? 0));
        }
    }

    protected function exigirTransaccion(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('El arqueo de caja se ejecuta dentro de una transacción.');
        }
    }
}
