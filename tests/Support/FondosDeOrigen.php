<?php

namespace Tests\Support;

use App\Models\Banco;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\Moneda;
use App\Models\MovimientoBancario;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use App\Services\EfectivoTurnoService;
use Illuminate\Support\Facades\DB;

/**
 * Ayudas de las pruebas de la fase 3 (toda salida indica su caja o banco de origen y se rechaza sin fondos).
 * Requiere DatabaseTransactions.
 */
trait FondosDeOrigen
{
    protected function cuentaBancaria(string $banco, string $moneda, string $codigoContable, float $saldo = 0): CuentaBancaria
    {
        return CuentaBancaria::create([
            'banco_id' => Banco::firstOrCreate(['codigo' => $banco], ['nombre' => $banco.' prueba', 'activo' => true])->id,
            'numero_cuenta' => $banco.'-'.$moneda.'-'.bin2hex(random_bytes(3)), 'tipo_cuenta' => 'Corriente', 'alias' => $banco.' '.$moneda,
            'moneda_id' => Moneda::idPorCodigo($moneda), 'cuenta_contable_id' => CuentaContable::where('codigo', $codigoContable)->firstOrFail()->id,
            'saldo_actual' => $saldo, 'activa' => true,
        ]);
    }

    /** @return array<int, array{string, float, float}> */
    protected function lineasAsiento(int $asientoId): array
    {
        return DB::table('detalle_asientos')->join('cuentas_contables', 'cuentas_contables.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $asientoId)->orderBy('detalle_asientos.id')->get()
            ->map(fn ($l) => [$l->codigo, (float) $l->debe, (float) $l->haber])->all();
    }

    protected function tasaOficialDelDia(float $venta): void
    {
        DB::table('tipos_cambio')->insert([
            'fecha' => now()->toDateString(), 'moneda_origen_id' => Moneda::idPorCodigo('USD'), 'moneda_destino_id' => Moneda::idPorCodigo('NIO'),
            'tasa_compra' => $venta - 0.3, 'tasa_venta' => $venta, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function esperadoNio(SesionCaja $caja): float
    {
        return app(EfectivoTurnoService::class)->esperadoNio($caja->fresh());
    }

    protected function cajaAbierta(string $email, float $apertura): SesionCaja
    {
        return SesionCaja::create(['user_id' => $this->crearUsuario($email, 'recepcion', 'Recepción / Caja')->id,
            'monto_apertura' => $apertura, 'estado' => 'abierta', 'fecha_apertura' => now()]);
    }

    protected function salidaDeCaja(string $documentoTipo, int $documentoId): MovimientoCaja
    {
        return MovimientoCaja::where('documento_tipo', $documentoTipo)->where('documento_id', $documentoId)->where('sentido', 'salida')->sole();
    }

    protected function retiroBancario(string $documentoTipo, int $documentoId): MovimientoBancario
    {
        return MovimientoBancario::where('modulo_origen', $documentoTipo)->where('referencia_id', $documentoId)->where('tipo', 'retiro')->sole();
    }

    protected function sinSalidas(string $documentoTipo): void
    {
        $this->assertSame(0, MovimientoCaja::where('documento_tipo', $documentoTipo)->count(), 'Sin salida de caja.');
        $this->assertSame(0, MovimientoBancario::where('modulo_origen', $documentoTipo)->count(), 'Sin movimiento bancario.');
    }
}
