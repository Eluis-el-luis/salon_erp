<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\SesionCaja;
use App\Models\Transferencia;
use App\Services\DivisaService;
use App\Services\EfectivoTurnoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BankBalanceFixtures;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * CAJ-04 y decisión 2. Depósitos, transferencias y la mesa de cambio bloquean la caja antes de leer su efectivo, exigen
 * que siga abierta y que use el cálculo por sesión, y la comisión de una transferencia sale siempre del origen: una caja
 * de origen debe cubrir monto + comisión y el asiento acredita esa caja (antes se acreditaba el banco destino sin bajar
 * su saldo, y la caja solo validaba el monto).
 */
class SalidasDeCajaConCandadoTest extends TestCase
{
    use BankBalanceFixtures, DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // Álvaro con caja abierta: C$ 5,000
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function cajaABanco(int $bancoId, float $monto, float $comision)
    {
        return $this->post('/bancos/transferir', [
            'origen_tipo' => 'sesion', 'origen_id' => $this->caja->id, 'destino_tipo' => 'banco', 'destino_id' => $bancoId,
            'monto' => $monto, 'comision' => $comision, 'concepto' => 'Depósito con comisión',
        ]);
    }

    /** @return array<int, array{string, float, float}> */
    private function lineas(int $asientoId): array
    {
        return DB::table('detalle_asientos')->join('cuentas_contables', 'cuentas_contables.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $asientoId)->orderBy('detalle_asientos.id')->get()
            ->map(fn ($l) => [$l->codigo, (float) $l->debe, (float) $l->haber])->all();
    }

    public function test_la_caja_de_origen_debe_cubrir_monto_mas_comision(): void
    {
        $banco = $this->bankFixture(0);

        $this->cajaABanco($banco->id, 4995, 10)->assertSessionHasErrors('error');

        $this->assertSame(0, Transferencia::count());
        $this->assertEquals(5000, app(EfectivoTurnoService::class)->esperadoNio($this->caja->fresh()));
    }

    public function test_la_comision_sale_de_la_caja_y_el_banco_recibe_el_monto(): void
    {
        $banco = $this->bankFixture(0);

        $this->cajaABanco($banco->id, 1000, 10)->assertSessionHasNoErrors();

        $transferencia = Transferencia::sole();
        $asiento = AsientoContable::where('numero_asiento', 'DEP-'.str_pad($transferencia->id, 5, '0', STR_PAD_LEFT))->sole();
        $this->assertSame([
            [$banco->cuentaContable->codigo, 1000.0, 0.0],
            ['1.1.1', 0.0, 1000.0],
            ['6.9', 10.0, 0.0],
            ['1.1.1', 0.0, 10.0],
        ], $this->lineas($asiento->id));
        $this->assertEquals(1000, $banco->fresh()->saldo_actual, 'El banco recibe el monto; la comisión no sale de él.');
        $this->assertEquals(3990, app(EfectivoTurnoService::class)->esperadoNio($this->caja->fresh()));
    }

    public function test_los_dolares_de_la_caja_cubren_monto_mas_comision(): void
    {
        $banco = $this->bankFixture(0, 'BAC', true);
        DB::transaction(fn () => (new DivisaService)->ingresarDivisas('USD', 'App\Models\SesionCaja', $this->caja->id, 100, 36));

        $this->cajaABanco($banco->id, 100, 1)->assertSessionHasErrors('error');
        $this->cajaABanco($banco->id, 99, 1)->assertSessionHasNoErrors();

        $this->assertEquals(0, app(EfectivoTurnoService::class)->posicion($this->caja->fresh())['usd']);
        $this->assertEquals(99, $banco->fresh()->saldo_actual);
        $asiento = AsientoContable::where('numero_asiento', 'DEP-'.str_pad(Transferencia::sole()->id, 5, '0', STR_PAD_LEFT))->sole();
        $this->assertSame(['1.1.1.2', 0.0, 36.0], $this->lineas($asiento->id)[3], 'La comisión en dólares sale de la caja en dólares, al costo.');
    }

    public function test_el_deposito_bloquea_la_caja_antes_de_leer_su_efectivo(): void
    {
        $banco = $this->bankFixture(0);
        $bloqueos = [];
        DB::listen(function ($q) use (&$bloqueos) {
            if (str_contains($q->sql, 'cash_sessions') && str_contains(strtolower($q->sql), 'for update')) {
                $bloqueos[] = $q->sql;
            }
        });

        $this->post('/bancos/depositar', ['cuenta_destino_id' => $banco->id, 'monto' => 100, 'caja_origen_id' => $this->caja->id, 'moneda' => 'nio'])
            ->assertSessionHasNoErrors();

        $this->assertNotEmpty($bloqueos, 'La caja de origen se lee con FOR UPDATE.');
    }

    public function test_no_se_mueven_fondos_de_una_caja_cerrada(): void
    {
        $banco = $this->bankFixture(0);
        $this->caja->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);

        $this->post('/bancos/depositar', ['cuenta_destino_id' => $banco->id, 'monto' => 100, 'caja_origen_id' => $this->caja->id, 'moneda' => 'nio'])
            ->assertSessionHasErrors('error');
        $this->assertSame(0, Transferencia::count());
    }

    public function test_una_caja_abierta_antes_del_cambio_no_mueve_fondos_hasta_cerrarse(): void
    {
        $banco = $this->bankFixture(0);
        $vieja = SesionCaja::create(['user_id' => $this->crearUsuario('recep-v1@t.com', 'recepcion', 'Recepción / Caja')->id, 'monto_apertura' => 5000,
            'estado' => 'abierta', 'fecha_apertura' => now(), 'calculo_version' => SesionCaja::CALCULO_ANTERIOR]);

        $this->post('/bancos/depositar', ['cuenta_destino_id' => $banco->id, 'monto' => 100, 'caja_origen_id' => $vieja->id, 'moneda' => 'nio'])
            ->assertSessionHasErrors(['error' => 'La caja #'.$vieja->id.' se abrió antes del arqueo por sesión: ciérrala y abre una nueva para mover fondos.']);
        $this->post('/mesa-cambio/operar', [
            'tipo' => 'compra', 'monto_usd' => 10, 'tasa_aplicada' => 36.5, 'tasa_oficial' => 36.5,
            'origen_tipo' => 'sesion', 'origen_id' => $vieja->id, 'destino_tipo' => 'sesion', 'destino_id' => $vieja->id,
        ])->assertSessionHasErrors('error');

        $this->assertSame(0, Transferencia::count());
        $this->assertSame(0, DB::table('operaciones_cambio')->count());
    }
}
