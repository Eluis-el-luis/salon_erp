<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\Banco;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\Moneda;
use App\Models\MovimientoBancario;
use App\Models\Transferencia;
use App\Services\DivisaService;
use App\Services\FondosService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 2d (2026-12-23): una transferencia en dólares que SALE de una cuenta bancaria fallaba siempre ("Se requiere la
 * tasa de valoración..."): la cuenta bancaria en dólares no lleva costo promedio y nadie fijaba la tasa. Ahora los
 * dólares que salen del banco se valoran a la tasa oficial del día de la transferencia (sin ella se rechaza sin
 * efectos), la comisión sale del mismo origen a esa tasa y, si el destino es una caja, los dólares entran a su saldo
 * físico (saldos_moneda) a esa misma tasa, para que el arqueo en dólares los espere.
 */
class TransferenciaDolaresDesdeBancoTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // 2026-11-20, Álvaro con caja abierta
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function cuentaUsd(string $banco, string $codigoContable, float $saldo): CuentaBancaria
    {
        return CuentaBancaria::create([
            'banco_id' => Banco::firstOrCreate(['codigo' => $banco], ['nombre' => $banco.' prueba', 'activo' => true])->id,
            'numero_cuenta' => $banco.'-USD-'.bin2hex(random_bytes(3)), 'tipo_cuenta' => 'Corriente', 'alias' => $banco.' USD',
            'moneda_id' => Moneda::idPorCodigo('USD'), 'cuenta_contable_id' => CuentaContable::where('codigo', $codigoContable)->firstOrFail()->id,
            'saldo_actual' => $saldo, 'activa' => true,
        ]);
    }

    private function tasaOficial(float $venta): void
    {
        DB::table('tipos_cambio')->insert([
            'fecha' => now()->toDateString(), 'moneda_origen_id' => Moneda::idPorCodigo('USD'), 'moneda_destino_id' => Moneda::idPorCodigo('NIO'),
            'tasa_compra' => $venta - 0.3, 'tasa_venta' => $venta, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function transferir(string $origenTipo, int $origenId, string $destinoTipo, int $destinoId, float $monto, float $comision = 0)
    {
        return $this->post('/bancos/transferir', ['origen_tipo' => $origenTipo, 'origen_id' => $origenId, 'destino_tipo' => $destinoTipo,
            'destino_id' => $destinoId, 'monto' => $monto, 'comision' => $comision, 'concepto' => 'Traslado de dólares']);
    }

    /** @return array<int, array{string, float, float}> */
    private function lineasDe(Transferencia $t): array
    {
        $asiento = AsientoContable::where('modulo_origen', 'transferencias')->where('referencia_id', $t->id)->sole();

        return DB::table('detalle_asientos')->join('cuentas_contables', 'cuentas_contables.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $asiento->id)->orderBy('detalle_asientos.id')->get()
            ->map(fn ($l) => [$l->codigo, (float) $l->debe, (float) $l->haber])->all();
    }

    public function test_banco_en_dolares_a_otro_banco_en_dolares_a_la_tasa_oficial_con_comision(): void
    {
        $bac = $this->cuentaUsd('BAC', '1.1.2.3', 500);
        $lafise = $this->cuentaUsd('LAFISE', '1.1.2.4', 0);
        $this->tasaOficial(36.80);

        $this->transferir('banco', $bac->id, 'banco', $lafise->id, 100, 2)->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertEquals(398, $bac->fresh()->saldo_actual, 'Sale monto + comisión, en dólares.');
        $this->assertEquals(100, $lafise->fresh()->saldo_actual);
        // US$ 100 x 36.80 = C$ 3,680; comisión US$ 2 x 36.80 = C$ 73.60, del mismo origen.
        $this->assertSame([
            ['1.1.2.4', 3680.0, 0.0],
            ['1.1.2.3', 0.0, 3680.0],
            ['6.9', 73.6, 0.0],
            ['1.1.2.3', 0.0, 73.6],
        ], $this->lineasDe(Transferencia::latest('id')->first()));
        $this->assertSame(['cargo', 'retiro'], MovimientoBancario::where('cuenta_bancaria_id', $bac->id)->pluck('tipo')->sort()->values()->all());
    }

    public function test_banco_en_dolares_a_caja_entra_al_saldo_fisico_de_la_caja(): void
    {
        $bac = $this->cuentaUsd('BAC', '1.1.2.3', 200);
        $this->tasaOficial(36.80);

        $this->transferir('banco', $bac->id, 'sesion', $this->caja->id, 50)->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertEquals(150, $bac->fresh()->saldo_actual);
        $saldo = app(DivisaService::class)->saldoDivisas('USD', FondosService::SESION, $this->caja->id);
        $this->assertEquals(50, $saldo['saldo'], 'Los dólares retirados del banco entran a la caja (el arqueo USD los espera).');
        $this->assertEquals(36.80, $saldo['costo_promedio'], 'A la misma tasa con la que se asientan.');
        $this->assertSame([['1.1.1.2', 1840.0, 0.0], ['1.1.2.3', 0.0, 1840.0]], $this->lineasDe(Transferencia::latest('id')->first()));
    }

    public function test_sin_tasa_oficial_del_dia_se_rechaza_sin_efectos(): void
    {
        $bac = $this->cuentaUsd('BAC', '1.1.2.3', 200);
        $lafise = $this->cuentaUsd('LAFISE', '1.1.2.4', 0);
        $asientos = DB::table('asientos_contables')->count();

        $this->transferir('banco', $bac->id, 'banco', $lafise->id, 50)
            ->assertSessionHasErrors(['error' => 'No hay tasa oficial del dólar registrada para el 20/11/2026: regístrela en la Mesa de Cambio antes de registrar un movimiento de una cuenta en dólares.']);

        $this->assertEquals(200, $bac->fresh()->saldo_actual);
        $this->assertEquals(0, $lafise->fresh()->saldo_actual);
        $this->assertSame($asientos, DB::table('asientos_contables')->count());
        $this->assertSame(0, MovimientoBancario::whereIn('cuenta_bancaria_id', [$bac->id, $lafise->id])->count());
    }

    public function test_sin_fondos_en_dolares_se_rechaza_sin_efectos(): void
    {
        $bac = $this->cuentaUsd('BAC', '1.1.2.3', 50);
        $this->tasaOficial(36.80);

        $this->transferir('banco', $bac->id, 'sesion', $this->caja->id, 50, 1)->assertSessionHasErrors('error');

        $this->assertEquals(50, $bac->fresh()->saldo_actual);
        $this->assertEquals(0, app(DivisaService::class)->saldoDivisas('USD', FondosService::SESION, $this->caja->id)['saldo']);
    }
}
