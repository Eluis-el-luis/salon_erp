<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\MovimientoBancario;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use App\Support\Cuentas;
use App\Support\OrigenSalida;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ORIGEN DE LAS SALIDAS DE DINERO (fase 3 del arqueo, 2026-12-23).
 *
 * Toda salida (caja chica, gasto, retiro, compra de contado, abono a proveedor, adelanto, nómina, devolución) dice de
 * qué caja abierta o cuenta bancaria sale, se rechaza si ese origen no tiene fondos y deja su rastro en el origen:
 *  - caja en córdobas: una fila `salida` en movimientos_caja (el arqueo la resta del esperado);
 *  - caja en dólares: el egreso de saldos_moneda al costo promedio y su fila en movimientos_caja;
 *  - banco: un MovimientoBancario `retiro` (modulo_origen = tipo de documento, referencia_id = documento) y la baja de
 *    saldo_actual, en la moneda de la cuenta.
 * El asiento del documento usa la cuenta contable del origen: la de la caja (1.1.1 / 1.1.1.2) o la de la cuenta
 * bancaria real (nunca un banco fijo). Las reversiones devuelven el dinero al mismo origen (reintegrar()).
 *
 * Todo se llama dentro de la transacción del documento: si algo falla, no queda nada.
 */
class OrigenFondosService
{
    /** Métodos que salen de una cuenta bancaria (el resto, solo `efectivo`, sale de una caja). */
    public const METODOS_BANCO = ['banco', 'bac', 'lafise', 'transferencia', 'tarjeta'];

    public function __construct(private FondosService $fondos, private DivisaService $divisas) {}

    public static function esBanco(?string $metodo): bool
    {
        return in_array($metodo, self::METODOS_BANCO, true);
    }

    /**
     * Resuelve y bloquea el origen. Efectivo sin caja indicada: la caja abierta de quien registra. Banco: la cuenta
     * indicada, activa y de la moneda de la salida (no hay cuenta por defecto).
     */
    public function resolver(string $metodo, ?int $cajaId, ?int $cuentaBancariaId, string $moneda = 'NIO', ?int $usuarioId = null): OrigenSalida
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('El origen de una salida se bloquea dentro de una transacción.');
        }
        $moneda = strtoupper($moneda);
        if (! in_array($moneda, ['NIO', 'USD'], true)) {
            throw new ContabilidadException('Moneda de la salida no admitida: '.$moneda.'.');
        }

        if (self::esBanco($metodo)) {
            if (! $cuentaBancariaId) {
                throw new ContabilidadException('Indique la cuenta bancaria de la que sale el dinero. No se registró nada.');
            }
            try {
                $cuenta = app(BankBalanceService::class)->lockAccounts([(int) $cuentaBancariaId])->get((int) $cuentaBancariaId);
            } catch (\RuntimeException $e) {
                throw new ContabilidadException('La cuenta bancaria de origen no existe o está inactiva. No se registró nada.');
            }
            if (in_array($metodo, ['bac', 'lafise'], true) && strtoupper((string) $cuenta->banco?->codigo) !== strtoupper($metodo)) {
                throw new ContabilidadException('La cuenta '.$cuenta->etiqueta().' no es de '.strtoupper($metodo).'. No se registró nada.');
            }
            if ($cuenta->esEnDolares() !== ($moneda === 'USD')) {
                throw new ContabilidadException('La cuenta '.$cuenta->etiqueta().' es en '.($cuenta->esEnDolares() ? 'dólares' : 'córdobas')
                    .': no puede pagar una salida en '.($moneda === 'USD' ? 'dólares' : 'córdobas').'. No se registró nada.');
            }

            return new OrigenSalida(OrigenSalida::BANCO, null, $cuenta, $moneda);
        }

        if ($metodo !== 'efectivo') {
            throw new ContabilidadException('Forma de pago no válida: '.$metodo.'.');
        }
        $cajaId = $cajaId ?: SesionCaja::where('user_id', $usuarioId ?? auth()->id())->where('estado', 'abierta')->value('id');
        if (! $cajaId) {
            throw new ContabilidadException('Indique la caja abierta de la que sale el efectivo: quien registra no tiene una caja abierta. No se registró nada.');
        }
        try {
            $caja = $this->fondos->bloquearCajas([(int) $cajaId])[(int) $cajaId];
        } catch (ContabilidadException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new ContabilidadException($e->getMessage().' No se registró nada.');
        }

        return new OrigenSalida(OrigenSalida::CAJA, $caja, null, $moneda);
    }

    /** Disponible del origen, en su moneda (el mismo cálculo del arqueo para una caja). */
    public function disponible(OrigenSalida $o): float
    {
        if (! $o->esCaja()) {
            return round((float) $o->cuenta->saldo_actual, 2);
        }

        return $o->moneda === 'USD'
            ? round((float) $this->divisas->saldoDivisas('USD', FondosService::SESION, (int) $o->caja->id)['saldo'], 2)
            : round($this->fondos->efectivoNioDisponible($o->caja), 2);
    }

    /** Rechaza la salida si el origen no cubre el monto (en la moneda del origen). */
    public function exigirFondos(OrigenSalida $o, float $monto): void
    {
        $disponible = $this->disponible($o);
        if (round($monto, 2) > $disponible) {
            throw new ContabilidadException('Fondos insuficientes en '.$o->etiqueta().': disponible '.$o->simbolo().number_format($disponible, 2)
                .', se necesitan '.$o->simbolo().number_format($monto, 2).'. No se registró nada.');
        }
    }

    /**
     * Tasa con que la salida se asienta en córdobas: 1 en córdobas; en dólares, el costo promedio de la caja o la tasa
     * oficial del día si sale de una cuenta bancaria (no lleva costo promedio).
     */
    public function tasaValoracion(OrigenSalida $o, $fecha = null): float
    {
        if ($o->moneda === 'NIO') {
            return 1.0;
        }
        if (! $o->esCaja()) {
            return app(ContabilidadService::class)->tasaOficialUsd($fecha ?? now());
        }
        $costo = (float) $this->divisas->saldoDivisas('USD', FondosService::SESION, (int) $o->caja->id)['costo_promedio'];
        if ($costo <= 0) {
            throw new ContabilidadException('Los dólares de la caja #'.$o->caja->id.' no tienen costo promedio registrado. No se registró nada.');
        }

        return $costo;
    }

    /** Cuenta contable del origen: la de la caja (córdobas 1.1.1, dólares 1.1.1.2) o la de la cuenta bancaria real. */
    public function cuentaContable(OrigenSalida $o): int
    {
        if (! $o->esCaja()) {
            return $this->fondos->cuentaContableDeBanco($o->cuenta);
        }

        return app(ContabilidadService::class)->cuentaIdPorCodigo($o->moneda === 'USD' ? Cuentas::codigo('caja_usd') : Cuentas::codigo('caja'));
    }

    /**
     * Registra la salida en el origen (ya validada con exigirFondos). $monto va en la moneda del origen; $tasa, solo en
     * dólares (la de tasaValoracion()).
     */
    public function registrarSalida(OrigenSalida $o, float $monto, string $tipo, string $documentoTipo, int $documentoId, ?int $asientoId, string $descripcion, ?float $tasa = null, $fecha = null): void
    {
        $monto = round($monto, 2);
        if ($monto <= 0) {
            return;
        }
        $this->exigirFondos($o, $monto);

        if ($o->esCaja()) {
            if ($o->moneda === 'USD') {
                $this->divisas->egresarDivisas('USD', FondosService::SESION, (int) $o->caja->id, $monto, (float) $tasa);
            }
            MovimientoCaja::create([
                'sesion_caja_id' => $o->caja->id, 'moneda' => $o->moneda, 'sentido' => MovimientoCaja::SALIDA, 'monto' => $monto,
                'tasa' => $o->moneda === 'USD' ? round((float) $tasa, 6) : null, 'tipo' => $tipo,
                'documento_tipo' => $documentoTipo, 'documento_id' => $documentoId, 'asiento_contable_id' => $asientoId,
                'user_id' => auth()->id() ?? $o->caja->user_id, 'descripcion' => mb_substr($descripcion, 0, 255), 'fecha' => now(),
            ]);

            return;
        }

        MovimientoBancario::create([
            'cuenta_bancaria_id' => $o->cuenta->id, 'moneda_id' => $o->cuenta->moneda_id, 'tipo' => 'retiro', 'monto' => $monto,
            'fecha' => $fecha ? Carbon::parse($fecha) : now(), 'concepto' => mb_substr($descripcion, 0, 255),
            'modulo_origen' => $documentoTipo, 'referencia_id' => $documentoId, 'estado_conciliacion' => 'pendiente',
            'asiento_contable_id' => $asientoId,
        ]);
        $o->cuenta->saldo_actual = round((float) $o->cuenta->saldo_actual - $monto, 2);
        $o->cuenta->save();
    }

    /**
     * Registra una ENTRADA de dinero en la caja o cuenta que la recibe (el abono de un deudor en adelantos): caja, fila
     * `entrada` en movimientos_caja (el arqueo la suma); banco, depósito y alza de saldo_actual.
     */
    public function registrarEntrada(OrigenSalida $o, float $monto, string $tipo, string $documentoTipo, int $documentoId, ?int $asientoId, string $descripcion, $fecha = null): void
    {
        $monto = round($monto, 2);
        if ($monto <= 0) {
            return;
        }
        if ($o->moneda !== 'NIO') {
            throw new ContabilidadException('Solo se registran entradas en córdobas. No se registró nada.');
        }

        if ($o->esCaja()) {
            MovimientoCaja::create([
                'sesion_caja_id' => $o->caja->id, 'moneda' => 'NIO', 'sentido' => MovimientoCaja::ENTRADA, 'monto' => $monto, 'tasa' => null,
                'tipo' => $tipo, 'documento_tipo' => $documentoTipo, 'documento_id' => $documentoId, 'asiento_contable_id' => $asientoId,
                'user_id' => auth()->id() ?? $o->caja->user_id, 'descripcion' => mb_substr($descripcion, 0, 255), 'fecha' => now(),
            ]);

            return;
        }

        MovimientoBancario::create([
            'cuenta_bancaria_id' => $o->cuenta->id, 'moneda_id' => $o->cuenta->moneda_id, 'tipo' => 'deposito', 'monto' => $monto,
            'fecha' => $fecha ? Carbon::parse($fecha) : now(), 'concepto' => mb_substr($descripcion, 0, 255),
            'modulo_origen' => $documentoTipo, 'referencia_id' => $documentoId, 'estado_conciliacion' => 'pendiente',
            'asiento_contable_id' => $asientoId,
        ]);
        $o->cuenta->saldo_actual = round((float) $o->cuenta->saldo_actual + $monto, 2);
        $o->cuenta->save();
    }

    /**
     * Revierte las ENTRADAS de un documento (registrarEntrada): el dinero sale de donde entró. Banco: retiro de la misma
     * cuenta. Caja: salida de la misma caja si sigue abierta; si ya cerró, de la caja abierta de quien revierte. Sin
     * fondos (o sin caja abierta) se rechaza. Un documento anterior a la fase 3 no tiene entradas: no hace nada.
     *
     * @return array<int, array{tipo: string, id: int, moneda: string, monto: float}>
     */
    public function revertirEntrada(string $documentoTipo, int $documentoId, string $tipo, ?int $asientoId, string $descripcion): array
    {
        $hechos = [];

        $depositos = MovimientoBancario::where('modulo_origen', $documentoTipo)->where('referencia_id', $documentoId)->where('tipo', 'deposito')->orderBy('id')->get();
        if ($depositos->isNotEmpty()) {
            $cuentas = app(BankBalanceService::class)->lockAccounts($depositos->pluck('cuenta_bancaria_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
            foreach ($depositos as $d) {
                $cuenta = $cuentas->get((int) $d->cuenta_bancaria_id);
                $this->exigirFondos(new OrigenSalida(OrigenSalida::BANCO, null, $cuenta, $cuenta->esEnDolares() ? 'USD' : 'NIO'), (float) $d->monto);
                MovimientoBancario::create([
                    'cuenta_bancaria_id' => $cuenta->id, 'moneda_id' => $d->moneda_id, 'tipo' => 'retiro', 'monto' => $d->monto,
                    'fecha' => now(), 'concepto' => mb_substr($descripcion, 0, 255), 'modulo_origen' => $documentoTipo,
                    'referencia_id' => $documentoId, 'estado_conciliacion' => 'pendiente', 'asiento_contable_id' => $asientoId,
                ]);
                $cuenta->saldo_actual = round((float) $cuenta->saldo_actual - (float) $d->monto, 2);
                $cuenta->save();
                $hechos[] = ['tipo' => OrigenSalida::BANCO, 'id' => (int) $cuenta->id, 'moneda' => $cuenta->esEnDolares() ? 'USD' : 'NIO', 'monto' => (float) $d->monto];
            }
        }

        $entradas = MovimientoCaja::where('documento_tipo', $documentoTipo)->where('documento_id', $documentoId)
            ->where('sentido', MovimientoCaja::ENTRADA)->whereNull('revierte_id')->orderBy('id')->get()
            ->reject(fn ($m) => MovimientoCaja::where('revierte_id', $m->id)->exists());
        foreach ($entradas as $e) {
            $original = SesionCaja::whereKey($e->sesion_caja_id)->lockForUpdate()->first();
            $cajaId = ($original && $original->estado === 'abierta' && ! $original->esCalculoAnterior())
                ? (int) $original->id
                : SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id');
            if (! $cajaId) {
                throw new ContabilidadException('La caja #'.$e->sesion_caja_id.' donde entró el efectivo ya cerró y quien revierte no tiene una caja abierta '
                    .'de donde devolver C$ '.number_format((float) $e->monto, 2).'. Abra una caja y repita. No se revirtió nada.');
            }
            $caja = $this->fondos->bloquearCajas([(int) $cajaId])[(int) $cajaId];
            $this->exigirFondos(new OrigenSalida(OrigenSalida::CAJA, $caja, null, 'NIO'), (float) $e->monto);
            MovimientoCaja::create([
                'sesion_caja_id' => $caja->id, 'moneda' => 'NIO', 'sentido' => MovimientoCaja::SALIDA, 'monto' => $e->monto, 'tasa' => null,
                'tipo' => $tipo, 'documento_tipo' => $documentoTipo, 'documento_id' => $documentoId, 'asiento_contable_id' => $asientoId,
                'user_id' => auth()->id() ?? $caja->user_id, 'revierte_id' => $e->id, 'descripcion' => mb_substr($descripcion, 0, 255), 'fecha' => now(),
            ]);
            $hechos[] = ['tipo' => OrigenSalida::CAJA, 'id' => (int) $caja->id, 'moneda' => 'NIO', 'monto' => (float) $e->monto];
        }

        return $hechos;
    }

    /** Cuenta contable donde entró el dinero de un documento (registrarEntrada). Null si es anterior a la fase 3. */
    public function cuentaContableDeEntrada(string $documentoTipo, int $documentoId): ?int
    {
        $deposito = MovimientoBancario::where('modulo_origen', $documentoTipo)->where('referencia_id', $documentoId)->where('tipo', 'deposito')->orderBy('id')->first();
        if ($deposito) {
            return $this->fondos->cuentaContableDeBanco($deposito->cuentaBancaria()->with('banco')->firstOrFail());
        }
        $entrada = MovimientoCaja::where('documento_tipo', $documentoTipo)->where('documento_id', $documentoId)
            ->where('sentido', MovimientoCaja::ENTRADA)->whereNull('revierte_id')->orderBy('id')->first();

        return $entrada ? app(ContabilidadService::class)->cuentaIdPorCodigo(Cuentas::codigo('caja')) : null;
    }

    /**
     * Devuelve al origen lo que salió por un documento que se revierte (anulación de nómina o de compra, reversión de un
     * adelanto...). Banco: depósito en la misma cuenta. Caja: entrada en la misma caja si sigue abierta; si ya cerró, en
     * la caja abierta de quien revierte; sin caja abierta, se rechaza. Un documento anterior a la fase 3 (sin salida
     * registrada) no devuelve nada: conserva el comportamiento anterior.
     *
     * @return array<int, array{tipo: string, id: int, moneda: string, monto: float}>
     */
    public function reintegrar(string $documentoTipo, int $documentoId, string $tipo, ?int $asientoId, string $descripcion): array
    {
        $hechos = [];

        $retiros = MovimientoBancario::where('modulo_origen', $documentoTipo)->where('referencia_id', $documentoId)->where('tipo', 'retiro')->orderBy('id')->get();
        if ($retiros->isNotEmpty()) {
            $cuentas = app(BankBalanceService::class)->lockAccounts($retiros->pluck('cuenta_bancaria_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
            foreach ($retiros as $r) {
                $cuenta = $cuentas->get((int) $r->cuenta_bancaria_id);
                MovimientoBancario::create([
                    'cuenta_bancaria_id' => $cuenta->id, 'moneda_id' => $r->moneda_id, 'tipo' => 'deposito', 'monto' => $r->monto,
                    'fecha' => now(), 'concepto' => mb_substr($descripcion, 0, 255), 'modulo_origen' => $documentoTipo,
                    'referencia_id' => $documentoId, 'estado_conciliacion' => 'pendiente', 'asiento_contable_id' => $asientoId,
                ]);
                $cuenta->saldo_actual = round((float) $cuenta->saldo_actual + (float) $r->monto, 2);
                $cuenta->save();
                $hechos[] = ['tipo' => OrigenSalida::BANCO, 'id' => (int) $cuenta->id, 'moneda' => $cuenta->esEnDolares() ? 'USD' : 'NIO', 'monto' => (float) $r->monto];
            }
        }

        $salidas = MovimientoCaja::where('documento_tipo', $documentoTipo)->where('documento_id', $documentoId)
            ->where('sentido', MovimientoCaja::SALIDA)->whereNull('revierte_id')->orderBy('id')->get()
            ->reject(fn ($m) => MovimientoCaja::where('revierte_id', $m->id)->exists());
        foreach ($salidas as $s) {
            $original = SesionCaja::whereKey($s->sesion_caja_id)->lockForUpdate()->first();
            $cajaId = ($original && $original->estado === 'abierta' && ! $original->esCalculoAnterior())
                ? (int) $original->id
                : SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id');
            if (! $cajaId) {
                throw new ContabilidadException('La caja #'.$s->sesion_caja_id.' de donde salió el efectivo ya cerró y quien revierte no tiene una caja abierta '
                    .'donde reingresar '.($s->moneda === 'USD' ? 'US$ ' : 'C$ ').number_format((float) $s->monto, 2).'. Abra una caja y repita. No se revirtió nada.');
            }
            $caja = $this->fondos->bloquearCajas([(int) $cajaId])[(int) $cajaId];
            if ($s->moneda === 'USD') {
                $this->divisas->ingresarDivisas('USD', FondosService::SESION, (int) $caja->id, (float) $s->monto, (float) $s->tasa);
            }
            MovimientoCaja::create([
                'sesion_caja_id' => $caja->id, 'moneda' => $s->moneda, 'sentido' => MovimientoCaja::ENTRADA, 'monto' => $s->monto,
                'tasa' => $s->tasa, 'tipo' => $tipo, 'documento_tipo' => $documentoTipo, 'documento_id' => $documentoId,
                'asiento_contable_id' => $asientoId, 'user_id' => auth()->id() ?? $caja->user_id, 'revierte_id' => $s->id,
                'descripcion' => mb_substr($descripcion, 0, 255), 'fecha' => now(),
            ]);
            $hechos[] = ['tipo' => OrigenSalida::CAJA, 'id' => (int) $caja->id, 'moneda' => $s->moneda, 'monto' => (float) $s->monto];
        }

        return $hechos;
    }

    /**
     * Bloquea por adelantado los orígenes a los que reintegrar() devolverá el dinero (cuentas bancarias de los retiros y
     * la caja de cada salida, o la de quien revierte), para conservar el orden de bloqueo «origen antes que inventario»
     * del registro. No cambia nada.
     */
    public function bloquearParaReintegro(string $documentoTipo, int $documentoId): void
    {
        $cuentas = MovimientoBancario::where('modulo_origen', $documentoTipo)->where('referencia_id', $documentoId)->where('tipo', 'retiro')
            ->pluck('cuenta_bancaria_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
        if ($cuentas) {
            app(BankBalanceService::class)->lockAccounts($cuentas);
        }
        $cajas = [];
        foreach (MovimientoCaja::where('documento_tipo', $documentoTipo)->where('documento_id', $documentoId)->where('sentido', MovimientoCaja::SALIDA)->get() as $s) {
            $original = SesionCaja::whereKey($s->sesion_caja_id)->first();
            $cajas[] = ($original && $original->estado === 'abierta' && ! $original->esCalculoAnterior())
                ? (int) $original->id
                : (int) SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id');
        }
        $cajas = array_values(array_unique(array_filter($cajas)));
        if ($cajas) {
            $this->fondos->bloquearCajas($cajas);
        }
    }

    /**
     * Cuenta contable de donde salió el dinero de un documento (para que su reversión vuelva a la misma cuenta). Null si
     * el documento es anterior a la fase 3 (sin salida registrada).
     */
    public function cuentaContableDeSalida(string $documentoTipo, int $documentoId): ?int
    {
        $retiro = MovimientoBancario::where('modulo_origen', $documentoTipo)->where('referencia_id', $documentoId)->where('tipo', 'retiro')->orderBy('id')->first();
        if ($retiro) {
            return $this->fondos->cuentaContableDeBanco($retiro->cuentaBancaria()->with('banco')->firstOrFail());
        }
        $salida = MovimientoCaja::where('documento_tipo', $documentoTipo)->where('documento_id', $documentoId)->where('sentido', MovimientoCaja::SALIDA)->orderBy('id')->first();
        if ($salida) {
            return app(ContabilidadService::class)->cuentaIdPorCodigo($salida->moneda === 'USD' ? Cuentas::codigo('caja_usd') : Cuentas::codigo('caja'));
        }

        return null;
    }

    /** ¿El documento ya registró su salida de fondos (fase 3)? Los anteriores no tienen. */
    public function tieneSalida(string $documentoTipo, int $documentoId): bool
    {
        return MovimientoBancario::where('modulo_origen', $documentoTipo)->where('referencia_id', $documentoId)->where('tipo', 'retiro')->exists()
            || MovimientoCaja::where('documento_tipo', $documentoTipo)->where('documento_id', $documentoId)->where('sentido', MovimientoCaja::SALIDA)->exists();
    }
}
