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
use Tests\Support\BankReconciliationFixtures;
use Tests\TestCase;

/**
 * POST /bancos/{cuenta}/conciliacion: cerrar un extracto deja en la bitacora quien lo guardo, cuando y con que cifras
 * (accion `banco.conciliacion`), en la misma transaccion que la conciliacion. Una conciliacion rechazada no deja fila.
 */
class BancoConciliacionBitacoraTest extends TestCase
{
    use DatabaseTransactions, BankReconciliationFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // Autosuficiente: BankReconciliationTest depende de un usuario ya existente en la base de pruebas (linea base roja).
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->actingAs(Usuario::create([
            'name' => 'Conciliador', 'email' => uniqid('conc').'@conc.test', 'password' => 'clave-segura-1',
            'role' => 'contador', 'role_id' => Rol::firstOrCreate(['name' => 'Conciliador contador'])->id, 'is_active' => true,
        ]));
        $this->bankDate('2032-08-25');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_cerrar_una_conciliacion_deja_la_fila_con_las_cifras(): void
    {
        $banco = $this->reconciliationBank();
        $a = $this->documentedEntry($banco, 100, 'abono', '2032-08-10');
        $transito = $this->documentedEntry($banco, 10, 'cargo', '2032-08-09');
        $filasAntes = BitacoraAccion::where('accion', 'banco.conciliacion')->count();

        $this->post('/bancos/'.$banco->id.'/conciliacion', $this->reconciliationPayload('2032-08-10', 100, [$a->id]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $conciliacion = DB::table('conciliaciones_bancarias')->where('cuenta_bancaria_id', $banco->id)->sole();
        $this->assertSame($filasAntes + 1, BitacoraAccion::where('accion', 'banco.conciliacion')->count());
        $fila = BitacoraAccion::where('accion', 'banco.conciliacion')->latest('id')->first();
        $this->assertSame((int) $conciliacion->id, (int) $fila->documento_id);
        $this->assertSame((int) $conciliacion->usuario_id, (int) $fila->usuario_id, 'Quien la guardo en bitacora es quien figura en la conciliacion.');
        $this->assertSame('AC04B2B2R SYNTHETIC CUT', $fila->motivo, 'Las observaciones se guardan como motivo opcional.');
        $this->assertSame('contable', $fila->ambito);
        $this->assertSame((int) $banco->id, $fila->despues['cuenta_bancaria_id']);
        $this->assertSame('2032-08-10', $fila->despues['fecha']);
        $this->assertEquals(100, $fila->despues['saldo_extracto']);
        $this->assertEquals(90, $fila->despues['saldo_libros']);
        $this->assertEquals(0, $fila->despues['diferencia']);
        $this->assertSame([(int) $a->id], $fila->despues['movimientos_conciliados']);
        $this->assertSame(1, $fila->despues['movimientos_en_transito'], 'El cargo no marcado queda en transito.');
        $this->assertSame('en_transito', DB::table('movimientos_bancarios')->find($transito->id)->estado_conciliacion);
    }

    public function test_sin_observaciones_el_motivo_queda_vacio_y_la_conciliacion_se_guarda(): void
    {
        $banco = $this->reconciliationBank();
        $a = $this->documentedEntry($banco, 100, 'abono', '2032-08-10');
        $payload = $this->reconciliationPayload('2032-08-10', 100, [$a->id]);
        $payload['observaciones'] = '';

        $this->post('/bancos/'.$banco->id.'/conciliacion', $payload)->assertSessionHasNoErrors()->assertSessionHas('success');

        $fila = BitacoraAccion::where('accion', 'banco.conciliacion')->latest('id')->first();
        $this->assertNull($fila->motivo);
    }

    public function test_una_conciliacion_que_no_cuadra_no_deja_fila_ni_conciliacion(): void
    {
        $banco = $this->reconciliationBank();
        $a = $this->documentedEntry($banco, 100, 'abono', '2032-08-10');
        $filasAntes = BitacoraAccion::where('accion', 'banco.conciliacion')->count();

        $this->post('/bancos/'.$banco->id.'/conciliacion', $this->reconciliationPayload('2032-08-10', 101, [$a->id]))->assertSessionHasErrors();

        $this->assertSame($filasAntes, BitacoraAccion::where('accion', 'banco.conciliacion')->count());
        $this->assertSame(0, DB::table('conciliaciones_bancarias')->where('cuenta_bancaria_id', $banco->id)->count());
    }

    public function test_si_la_bitacora_falla_no_se_guarda_la_conciliacion_ni_se_marcan_movimientos(): void
    {
        $banco = $this->reconciliationBank();
        $a = $this->documentedEntry($banco, 100, 'abono', '2032-08-10');
        $c = $this->documentedEntry($banco, 20, 'abono', '2032-08-15');
        $antes = DB::table('movimientos_bancarios')->orderBy('id')->get()->toJson();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });
        $nivel = DB::transactionLevel();

        $this->post('/bancos/'.$banco->id.'/conciliacion', $this->reconciliationPayload('2032-08-25', 120, [$a->id, $c->id]))
            ->assertSessionHasErrors();

        $this->assertSame(0, DB::table('conciliaciones_bancarias')->where('cuenta_bancaria_id', $banco->id)->count());
        $this->assertSame($antes, DB::table('movimientos_bancarios')->orderBy('id')->get()->toJson(), 'Ningun movimiento queda marcado.');
        $this->assertSame($nivel, DB::transactionLevel());
    }
}
