<?php

namespace App\Services;

use App\Models\CuentaBancaria;
use App\Models\SesionCaja;
use App\Support\Cuentas;
use Illuminate\Support\Facades\DB;

/**
 * TRAZABILIDAD DE BÓVEDAS (Mandamiento de Fondos):
 * Toda operación financiera debe saber de dónde sale el dinero y a dónde entra.
 * Este servicio enumera las "bóvedas" disponibles (turnos de caja y cuentas
 * bancarias), calcula su saldo disponible por moneda y resuelve la subcuenta
 * contable de cada una para que ContabilidadService no invente códigos.
 *
 * Ubicaciones soportadas (polimórficas, igual que saldos_moneda):
 *  - App\Models\SesionCaja   -> efectivo físico del turno (NIO y USD)
 *  - App\Models\CuentaBancaria -> cuenta bancaria (NIO o USD según moneda_id)
 */
class FondosService
{
    public const SESION = 'App\Models\SesionCaja';

    public const BANCO = 'App\Models\CuentaBancaria';

    /**
     * Lista de bóvedas activas con sus saldos por moneda.
     * Cada elemento: ['tipo','id','etiqueta','naturaleza','moneda','nio','usd','costo_promedio_usd','detalle'].
     */
    public function listarUbicaciones(): array
    {
        $ubicaciones = [];

        $sesiones = SesionCaja::with('usuario')
            ->where('estado', 'abierta')
            ->orderBy('fecha_apertura')
            ->get();

        foreach ($sesiones as $sesion) {
            if (CashRefundFunds::marked($sesion)) continue; // Not offered to unaccredited legacy spenders.
            $divisas = app(DivisaService::class)->saldoDivisas('USD', self::SESION, $sesion->id);

            $ubicaciones[] = [
                'tipo' => self::SESION,
                'id' => $sesion->id,
                'etiqueta' => 'Caja #'.$sesion->id.' — '.($sesion->usuario->name ?? 'Turno'),
                'naturaleza' => 'efectivo',
                'moneda' => 'NIO/USD',
                'nio' => $this->efectivoNioDisponible($sesion),
                'usd' => (float) $divisas['saldo'],
                'costo_promedio_usd' => (float) $divisas['costo_promedio'],
                'detalle' => 'Efectivo físico del turno (apertura + cobros del día)',
            ];
        }

        $cuentas = CuentaBancaria::with(['banco', 'moneda'])
            ->where('activa', true)
            ->orderBy('banco_id')
            ->get();

        foreach ($cuentas as $cuenta) {
            $esUsd = $cuenta->esEnDolares();
            $ubicaciones[] = [
                'tipo' => self::BANCO,
                'id' => $cuenta->id,
                'etiqueta' => $cuenta->etiqueta(),
                'naturaleza' => 'banco',
                'moneda' => $esUsd ? 'USD' : 'NIO',
                'nio' => $esUsd ? 0.0 : (float) $cuenta->saldo_actual,
                'usd' => $esUsd ? (float) $cuenta->saldo_actual : 0.0,
                'costo_promedio_usd' => 0.0, // en banco no se pondera: se mueve a valor libro
                'detalle' => ucfirst($cuenta->tipo_cuenta ?? '').' • '.$cuenta->numero_cuenta,
            ];
        }

        return $ubicaciones;
    }

    /**
     * Resuelve y valida una ubicación de fondos desde su representación polimórfica.
     */
    public function resolver(string $tipo, int $id): object
    {
        if ($tipo === self::SESION) {
            $sesion = SesionCaja::find($id);
            if (! $sesion || $sesion->estado !== 'abierta') {
                throw new \Exception('La caja seleccionada no existe o no tiene un turno abierto.');
            }
            CashRefundFunds::rejectLegacy($sesion);

            return $sesion;
        }

        if ($tipo === self::BANCO) {
            $cuenta = CuentaBancaria::with('moneda')->find($id);
            if (! $cuenta || ! $cuenta->activa) {
                throw new \Exception('La cuenta bancaria seleccionada no existe o está inactiva.');
            }

            return $cuenta;
        }

        throw new \Exception("Ubicación de fondos no soportada: [{$tipo}].");
    }

    /**
     * CAJ-04: bloquea las cajas que intervienen en un movimiento de fondos (en orden de id, después de los bancos),
     * para que dos salidas simultáneas no gasten el mismo efectivo y para que el cierre espere o vea el movimiento.
     * Cada caja debe seguir abierta y usar el cálculo por sesión (las abiertas antes del cambio deben cerrarse).
     *
     * @param  array<int, int>  $ids
     * @return array<int, SesionCaja> por id
     */
    public function bloquearCajas(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids, SORT_NUMERIC);
        $cajas = [];
        foreach ($ids as $id) {
            $sesion = SesionCaja::whereKey($id)->lockForUpdate()->first();
            if (! $sesion || $sesion->estado !== 'abierta') {
                throw new \Exception('La caja seleccionada no existe o no tiene un turno abierto.');
            }
            CashRefundFunds::rejectLegacy($sesion);
            if ($sesion->esCalculoAnterior()) {
                throw new \Exception('La caja #'.$sesion->id.' se abrió antes del arqueo por sesión: ciérrala y abre una nueva para mover fondos.');
            }
            $cajas[$id] = $sesion;
        }

        return $cajas;
    }

    /**
     * Efectivo NIO disponible en un turno. Es el mismo cálculo que usa el cierre de caja (EfectivoTurnoService): una
     * salida nunca ve un efectivo distinto del que el arqueo espera. Evita vender dos veces el mismo efectivo.
     */
    public function efectivoNioDisponible(SesionCaja $sesion): float
    {
        CashRefundFunds::rejectLegacy($sesion);

        return app(EfectivoTurnoService::class)->esperadoNio($sesion);
    }

    /**
     * Subcuenta contable que representa el efectivo NIO de una ubicación.
     */
    public function cuentaContableNio(object $ubicacion): int
    {
        $contabilidad = app(ContabilidadService::class);

        if ($ubicacion instanceof SesionCaja) {
            // Convención del sistema (AGENTS §5.4): el efectivo NIO se mueve en la
            // Caja General 1.1.1; los dólares físicos en la subcuenta 1.1.1.2.
            return $contabilidad->cuentaIdPorCodigo(Cuentas::codigo('caja'));
        }

        if ($ubicacion instanceof CuentaBancaria) {
            if ($ubicacion->esEnDolares()) {
                throw new \Exception('La cuenta bancaria seleccionada es en dólares: no puede mover córdobas.');
            }

            return $this->cuentaContableDeBanco($ubicacion);
        }

        throw new \Exception('Ubicación de fondos inválida para córdobas.');
    }

    /**
     * Subcuenta contable que representa la divisa USD de una ubicación.
     */
    public function cuentaContableUsd(object $ubicacion): int
    {
        $contabilidad = app(ContabilidadService::class);

        if ($ubicacion instanceof SesionCaja) {
            return $contabilidad->cuentaIdPorCodigo(Cuentas::codigo('caja_usd')); // Caja Dólares
        }

        if ($ubicacion instanceof CuentaBancaria) {
            if (! $ubicacion->esEnDolares()) {
                throw new \Exception('La cuenta bancaria seleccionada es en córdobas: no puede mover dólares.');
            }

            return $this->cuentaContableDeBanco($ubicacion);
        }

        throw new \Exception('Ubicación de fondos inválida para dólares.');
    }

    /**
     * Cuenta del mayor de una cuenta bancaria: prioriza el vínculo directo
     * (cuenta_contable_id); si es legacy, cae al mapeo histórico por código
     * de banco (BAC 1.1.2.2 / LAFISE 1.1.2.1).
     */
    public function cuentaContableDeBanco(CuentaBancaria $cuenta): int
    {
        $contabilidad = app(ContabilidadService::class);

        if ($cuenta->cuenta_contable_id) {
            return (int) $cuenta->cuenta_contable_id;
        }

        $codigo = strtoupper($cuenta->banco->codigo ?? 'LAFISE');

        return $contabilidad->cuentaIdPorCodigo($codigo === 'BAC' ? Cuentas::codigo('banco_bac') : Cuentas::codigo('banco_lafise'));
    }

    /**
     * Etiqueta breve de una ubicación polimórfica (para el historial de operaciones).
     */
    public static function etiquetaCorta(object $ubicacion): string
    {
        if ($ubicacion instanceof SesionCaja) {
            return 'Caja #'.$ubicacion->id;
        }

        if ($ubicacion instanceof CuentaBancaria) {
            return ($ubicacion->banco->codigo ?? 'BANCO').' '.($ubicacion->moneda->codigo ?? '');
        }

        return 'Bóveda';
    }

    /**
     * Movimientos pendientes de conciliar de una cuenta, hasta una fecha,
     * con su saldo acumulado inicial (desde la última conciliación cerrada).
     */
    public function saldoInicialConciliado(CuentaBancaria $cuenta): float
    {
        $ultima = $this->ultimaConciliacionCerrada($cuenta);

        return $ultima ? (float) $ultima->saldo_extracto : 0.0;
    }

    /** El llamador transaccional debe fijar primero el banco; no usar un snapshot previo. */
    public function ultimaConciliacionCerrada(CuentaBancaria $cuenta,bool $current=false): ?\App\Models\ConciliacionBancaria
    {
        if($current && DB::transactionLevel()===0)throw new \LogicException('La lectura actual del extracto requiere transacción.');
        $q=$cuenta->conciliaciones()->where('estado','cerrada')->orderByDesc('fecha')->orderByDesc('id');
        return ($current?$q->sharedLock():$q)->first();
    }
}
