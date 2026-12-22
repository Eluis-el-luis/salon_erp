<?php

namespace Tests\Feature\Permisos;

use App\Models\Rol;
use App\Models\Usuario;
use Carbon\Carbon;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BankBalanceFixtures;
use Tests\TestCase;

/**
 * Decision del propietario (2026-12-22): un cargo bancario PUEDE dejar la cuenta en saldo negativo (el banco ya lo
 * aplico), pero solo con aviso y confirmacion previos. Las transferencias y los depositos sin fondos se rechazan.
 */
class BancoCargoSaldoNegativoTest extends TestCase
{
    use DatabaseTransactions, BankBalanceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->actingAs(Usuario::create([
            'name' => 'Banco saldo', 'email' => uniqid('bs').'@bs.test', 'password' => 'clave-segura-1',
            'role' => 'contador', 'role_id' => Rol::firstOrCreate(['name' => 'Banco saldo contador'])->id, 'is_active' => true,
        ]));
        Carbon::setTestNow('2032-08-25 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function cargo(int $cuenta, float $monto, array $extra = []): array
    {
        return $extra + [
            'cuenta_bancaria_id' => $cuenta,
            'cuenta_contable_id' => DB::table('cuentas_contables')->where('codigo', '6.9')->value('id'),
            'monto' => $monto,
            'concepto' => 'Comision de prueba',
            'fecha' => '2032-08-25',
        ];
    }

    public function test_un_cargo_que_deja_saldo_negativo_sin_confirmar_se_rechaza_y_no_guarda_nada(): void
    {
        $banco = $this->bankFixture(10);
        $asientos = DB::table('asientos_contables')->count();

        $this->post('/bancos/cargo', $this->cargo($banco->id, 20))
            ->assertSessionHasErrors('error');

        $this->assertStringContainsString('saldo negativo', session('errors')->first('error'));
        $this->assertStringContainsString('-10.00', session('errors')->first('error'));
        $this->assertSame(10.0, (float) $banco->refresh()->saldo_actual);
        $this->assertSame(0, DB::table('movimientos_bancarios')->where('cuenta_bancaria_id', $banco->id)->count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count());
    }

    public function test_un_cargo_confirmado_deja_el_saldo_negativo_con_su_asiento_cuadrado(): void
    {
        $banco = $this->bankFixture(10);

        $this->post('/bancos/cargo', $this->cargo($banco->id, 20, ['confirmar_saldo_negativo' => '1']))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(-10.0, (float) $banco->refresh()->saldo_actual);
        $movimiento = DB::table('movimientos_bancarios')->where('cuenta_bancaria_id', $banco->id)->sole();
        $this->assertSame('cargo', $movimiento->tipo);
        $totales = DB::table('detalle_asientos')->where('asiento_id', $movimiento->asiento_contable_id)
            ->selectRaw('SUM(debe) d, SUM(haber) h')->first();
        $this->assertSame((float) $totales->d, (float) $totales->h);
        $this->assertSame(20.0, (float) $totales->d);
    }

    public function test_un_cargo_que_deja_el_saldo_en_cero_o_positivo_no_pide_confirmacion(): void
    {
        $banco = $this->bankFixture(20);

        $this->post('/bancos/cargo', $this->cargo($banco->id, 20))->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(0.0, (float) $banco->refresh()->saldo_actual, 'Dejar la cuenta exactamente en cero no es saldo negativo.');
    }

    public function test_la_confirmacion_no_se_aplica_a_un_abono(): void
    {
        $banco = $this->bankFixture(-50);
        $cuentaIngreso = DB::table('cuentas_contables')->where('codigo', '4.7')->value('id');

        $this->post('/bancos/abono', ['cuenta_bancaria_id' => $banco->id, 'cuenta_contable_id' => $cuentaIngreso, 'monto' => 10, 'concepto' => 'Interes', 'fecha' => '2032-08-25'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(-40.0, (float) $banco->refresh()->saldo_actual);
    }

    public function test_el_formulario_del_cargo_avisa_antes_de_enviar(): void
    {
        $this->bankFixture(10);

        $this->get('/bancos')->assertOk()
            ->assertSee('name="confirmar_saldo_negativo"', false)
            ->assertSee('confirmarSaldoNegativo', false)
            ->assertSee('Registrar cargo', false);
    }

    // ---- Verificacion: lo que ya se rechaza por falta de fondos (sin cambios de codigo) --------------------------

    public function test_una_transferencia_desde_un_banco_sin_fondos_se_rechaza(): void
    {
        $origen = $this->bankFixture(50, 'BAC');
        $destino = $this->bankFixture(0, 'LAFISE');

        $this->post('/bancos/transferir', [
            'origen_tipo' => 'banco', 'origen_id' => $origen->id, 'destino_tipo' => 'banco', 'destino_id' => $destino->id,
            'monto' => 60, 'concepto' => 'Sin fondos',
        ])->assertSessionHasErrors('error');

        $this->assertSame(50.0, (float) $origen->refresh()->saldo_actual);
        $this->assertSame(0.0, (float) $destino->refresh()->saldo_actual);
        $this->assertSame(0, DB::table('transferencias')->count());
    }

    public function test_la_comision_cuenta_como_salida_y_la_transferencia_se_rechaza_si_no_alcanza(): void
    {
        $origen = $this->bankFixture(50, 'BAC');
        $destino = $this->bankFixture(0, 'LAFISE');

        $this->post('/bancos/transferir', [
            'origen_tipo' => 'banco', 'origen_id' => $origen->id, 'destino_tipo' => 'banco', 'destino_id' => $destino->id,
            'monto' => 50, 'comision' => 5, 'concepto' => 'Alcanza el monto pero no la comision',
        ])->assertSessionHasErrors('error');

        $this->assertSame(50.0, (float) $origen->refresh()->saldo_actual);
        $this->assertSame(0, DB::table('transferencias')->count());
    }

    public function test_un_deposito_de_mas_efectivo_del_que_tiene_la_caja_se_rechaza(): void
    {
        $banco = $this->bankFixture(0);
        $caja = $this->bankCash(100);

        $this->post('/bancos/depositar', [
            'cuenta_destino_id' => $banco->id, 'caja_origen_id' => $caja->id, 'monto' => 150, 'moneda' => 'nio',
        ])->assertSessionHasErrors('error');

        $this->assertSame(0.0, (float) $banco->refresh()->saldo_actual);
        $this->assertSame(0, DB::table('transferencias')->count());
    }
}
