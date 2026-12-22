<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Usuario;
use Carbon\Carbon;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BankBalanceFixtures;
use Tests\Support\ComprobacionBitacoraOperacion;
use Tests\TestCase;

/**
 * Depositar, transferir, cargo y abono bancario dejan UNA fila `banco.movimiento` en la misma transaccion, con monto,
 * moneda, tasa (solo si salen dolares de una caja) y enlace al documento. En transferencia, cargo y abono el concepto
 * (obligatorio) se guarda como motivo.
 */
class BancoMovimientoBitacoraTest extends TestCase
{
    use DatabaseTransactions, BankBalanceFixtures, ComprobacionBitacoraOperacion;

    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->usuario = Usuario::create([
            'name' => 'Tesorero', 'email' => uniqid('te').'@te.test', 'password' => 'clave-segura-1',
            'role' => 'contador', 'role_id' => Rol::firstOrCreate(['name' => 'Tesorero contador'])->id, 'is_active' => true,
        ]);
        $this->actingAs($this->usuario);
        Carbon::setTestNow('2032-08-25 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function cuentaContable(string $codigo): int
    {
        return (int) DB::table('cuentas_contables')->where('codigo', $codigo)->value('id');
    }

    public function test_un_cargo_guarda_el_concepto_como_motivo_y_enlaza_el_movimiento(): void
    {
        $banco = $this->bankFixture(100);

        $this->post('/bancos/cargo', [
            'cuenta_bancaria_id' => $banco->id, 'cuenta_contable_id' => $this->cuentaContable('6.9'), 'monto' => 30,
            'concepto' => 'Comision mensual de mantenimiento', 'referencia_banco' => 'EXT-9',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $movimiento = DB::table('movimientos_bancarios')->where('cuenta_bancaria_id', $banco->id)->sole();
        $filas = $this->filasDe('banco.movimiento');
        $this->assertCount(1, $filas);
        $this->assertFilaDeOperacion($filas[0], 'movimiento_bancario', (int) $movimiento->id, '30.00', 'NIO', null, $this->usuario->id, [
            'tipo' => 'cargo',
            'cuenta_bancaria_id' => (int) $banco->id,
            'asiento_contable_id' => (int) $movimiento->asiento_contable_id,
            'saldo_resultante' => '70.00',
            'saldo_negativo_confirmado' => false,
        ]);
        $this->assertSame('Comision mensual de mantenimiento', $filas[0]->motivo, 'El concepto es el motivo.');
        $this->assertSame('contable', $filas[0]->ambito);
    }

    public function test_un_cargo_que_deja_saldo_negativo_confirmado_lo_deja_dicho_en_la_fila(): void
    {
        $banco = $this->bankFixture(10);

        $this->post('/bancos/cargo', [
            'cuenta_bancaria_id' => $banco->id, 'cuenta_contable_id' => $this->cuentaContable('6.9'), 'monto' => 25,
            'concepto' => 'Cargo del banco sin fondos', 'confirmar_saldo_negativo' => '1',
        ])->assertSessionHasNoErrors();

        $fila = $this->filasDe('banco.movimiento')->sole();
        $this->assertSame('-15.00', $fila->despues['saldo_resultante']);
        $this->assertTrue($fila->despues['saldo_negativo_confirmado']);
    }

    public function test_un_abono_deja_su_fila_con_el_concepto_como_motivo(): void
    {
        $banco = $this->bankFixture(0);

        $this->post('/bancos/abono', [
            'cuenta_bancaria_id' => $banco->id, 'cuenta_contable_id' => $this->cuentaContable('4.7'), 'monto' => 12.5,
            'concepto' => 'Intereses de la cuenta',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $movimiento = DB::table('movimientos_bancarios')->where('cuenta_bancaria_id', $banco->id)->sole();
        $fila = $this->filasDe('banco.movimiento')->sole();
        $this->assertFilaDeOperacion($fila, 'movimiento_bancario', (int) $movimiento->id, '12.50', 'NIO', null, $this->usuario->id, ['tipo' => 'abono', 'saldo_resultante' => '12.50']);
        $this->assertSame('Intereses de la cuenta', $fila->motivo);
    }

    public function test_una_transferencia_entre_bancos_registra_monto_comision_y_concepto(): void
    {
        $origen = $this->bankFixture(500, 'BAC');
        $destino = $this->bankFixture(0, 'LAFISE');

        $this->post('/bancos/transferir', [
            'origen_tipo' => 'banco', 'origen_id' => $origen->id, 'destino_tipo' => 'banco', 'destino_id' => $destino->id,
            'monto' => 200, 'comision' => 5, 'concepto' => 'Pago de alquiler del local',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $transferencia = DB::table('transferencias')->sole();
        $fila = $this->filasDe('banco.movimiento')->sole();
        $this->assertFilaDeOperacion($fila, 'transferencia', (int) $transferencia->id, '200.00', 'NIO', null, $this->usuario->id, [
            'tipo' => 'transferencia',
            'comision' => '5.00',
            'saldo_resultante_origen' => '295.00',
            'saldo_resultante_destino' => '200.00',
        ]);
        $this->assertSame('Pago de alquiler del local', $fila->motivo);
    }

    public function test_un_deposito_de_efectivo_nio_registra_caja_banco_y_monto(): void
    {
        $banco = $this->bankFixture(0);
        $caja = $this->bankCash(1000);

        $this->post('/bancos/depositar', [
            'cuenta_destino_id' => $banco->id, 'caja_origen_id' => $caja->id, 'monto' => 400, 'moneda' => 'nio', 'referencia_banco' => 'DEP-7',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $transferencia = DB::table('transferencias')->sole();
        $fila = $this->filasDe('banco.movimiento')->sole();
        $this->assertFilaDeOperacion($fila, 'transferencia', (int) $transferencia->id, '400.00', 'NIO', null, $this->usuario->id, [
            'tipo' => 'deposito',
            'saldo_resultante_banco' => '400.00',
            'referencia_banco' => 'DEP-7',
        ]);
        $this->assertSame((int) $caja->id, $fila->despues['origen']['id']);
        $this->assertSame((int) $banco->id, $fila->despues['destino']['id']);
    }

    public function test_un_deposito_de_dolares_guarda_la_tasa_de_valoracion(): void
    {
        $banco = $this->bankFixture(0, 'BAC', true);
        $caja = $this->bankCash(10000);
        $this->post('/mesa-cambio/operar', [
            'tipo' => 'compra', 'monto_usd' => 100, 'tasa_aplicada' => 36, 'tasa_oficial' => 36,
            'origen_tipo' => 'sesion', 'origen_id' => $caja->id, 'destino_tipo' => 'sesion', 'destino_id' => $caja->id,
        ])->assertSessionHasNoErrors();

        $this->post('/bancos/depositar', [
            'cuenta_destino_id' => $banco->id, 'caja_origen_id' => $caja->id, 'monto' => 40, 'moneda' => 'usd',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $transferencia = DB::table('transferencias')->sole();
        $fila = $this->filasDe('banco.movimiento')->sole();
        $this->assertFilaDeOperacion($fila, 'transferencia', (int) $transferencia->id, '40.00', 'USD', '36.000000', $this->usuario->id, ['tipo' => 'deposito']);
    }

    public function test_un_movimiento_rechazado_no_deja_fila(): void
    {
        $origen = $this->bankFixture(50, 'BAC');
        $destino = $this->bankFixture(0, 'LAFISE');

        $this->post('/bancos/transferir', [
            'origen_tipo' => 'banco', 'origen_id' => $origen->id, 'destino_tipo' => 'banco', 'destino_id' => $destino->id,
            'monto' => 60, 'concepto' => 'Sin fondos',
        ])->assertSessionHasErrors('error');

        $this->assertSame(0, BitacoraAccion::where('accion', 'banco.movimiento')->count());
    }

    public function test_si_la_bitacora_falla_ningun_movimiento_bancario_queda_guardado(): void
    {
        $origen = $this->bankFixture(500, 'BAC');
        $destino = $this->bankFixture(0, 'LAFISE');
        $caja = $this->bankCash(1000);
        $asientos = DB::table('asientos_contables')->count();
        $this->fallarLaBitacora();

        $this->post('/bancos/transferir', [
            'origen_tipo' => 'banco', 'origen_id' => $origen->id, 'destino_tipo' => 'banco', 'destino_id' => $destino->id,
            'monto' => 100, 'concepto' => 'Transferencia de prueba',
        ])->assertSessionHasErrors('error');
        $this->post('/bancos/cargo', ['cuenta_bancaria_id' => $origen->id, 'cuenta_contable_id' => $this->cuentaContable('6.9'), 'monto' => 10, 'concepto' => 'Cargo de prueba'])
            ->assertSessionHasErrors('error');
        $this->post('/bancos/abono', ['cuenta_bancaria_id' => $origen->id, 'cuenta_contable_id' => $this->cuentaContable('4.7'), 'monto' => 10, 'concepto' => 'Abono de prueba'])
            ->assertSessionHasErrors('error');
        $this->post('/bancos/depositar', ['cuenta_destino_id' => $destino->id, 'caja_origen_id' => $caja->id, 'monto' => 50, 'moneda' => 'nio'])
            ->assertSessionHasErrors('error');

        $this->assertSame(500.0, (float) $origen->refresh()->saldo_actual);
        $this->assertSame(0.0, (float) $destino->refresh()->saldo_actual);
        $this->assertSame(0, DB::table('movimientos_bancarios')->count());
        $this->assertSame(0, DB::table('transferencias')->count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count());
    }
}
