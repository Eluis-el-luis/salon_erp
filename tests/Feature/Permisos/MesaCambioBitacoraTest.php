<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\OperacionCambio;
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
 * POST /mesa-cambio/operar: cada operacion de divisas deja UNA fila `cambio.operar` en la misma transaccion, con el
 * monto en USD, la tasa aplicada y el enlace a la operacion (y su asiento). Una operacion rechazada no deja fila.
 */
class MesaCambioBitacoraTest extends TestCase
{
    use DatabaseTransactions, BankBalanceFixtures, ComprobacionBitacoraOperacion;

    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->usuario = Usuario::create([
            'name' => 'Cambista', 'email' => uniqid('cb').'@cb.test', 'password' => 'clave-segura-1',
            'role' => 'recepcion', 'role_id' => Rol::firstOrCreate(['name' => 'Cambista recepcion'])->id, 'is_active' => true,
        ]);
        $this->actingAs($this->usuario);
        Carbon::setTestNow('2032-08-25 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function operar(string $tipo, float $usd, float $tasa, int $cajaId, array $extra = [])
    {
        return $this->post('/mesa-cambio/operar', $extra + [
            'tipo' => $tipo, 'monto_usd' => $usd, 'tasa_aplicada' => $tasa, 'tasa_oficial' => $tasa,
            'origen_tipo' => 'sesion', 'origen_id' => $cajaId, 'destino_tipo' => 'sesion', 'destino_id' => $cajaId,
        ]);
    }

    public function test_una_compra_de_usd_deja_una_fila_con_monto_moneda_tasa_y_documento(): void
    {
        $caja = $this->bankCash(10000);

        $this->operar('compra', 200, 37, $caja->id, ['referencia' => 'REF-1'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $operacion = OperacionCambio::sole();
        $filas = $this->filasDe('cambio.operar');
        $this->assertCount(1, $filas, 'Una fila por operación.');
        $this->assertFilaDeOperacion($filas[0], 'operacion_cambio', (int) $operacion->id, '200.00', 'USD', '37.000000', $this->usuario->id, [
            'tipo' => 'compra',
            'monto_nio' => '7400.00',
            'asiento_contable_id' => (int) $operacion->asiento_contable_id,
            'referencia' => 'REF-1',
        ]);
        $this->assertSame('contable', $filas[0]->ambito);
        $this->assertNull($filas[0]->motivo, 'El motivo no es obligatorio en una operación normal.');
    }

    public function test_una_venta_de_usd_deja_otra_fila_con_su_diferencial(): void
    {
        $caja = $this->bankCash(10000);
        $this->operar('compra', 200, 37, $caja->id)->assertSessionHasNoErrors();

        $this->operar('venta', 50, 38, $caja->id)->assertSessionHasNoErrors()->assertSessionHas('success');

        $filas = $this->filasDe('cambio.operar');
        $this->assertCount(2, $filas);
        $venta = OperacionCambio::orderByDesc('id')->first();
        $this->assertFilaDeOperacion($filas[1], 'operacion_cambio', (int) $venta->id, '50.00', 'USD', '38.000000', $this->usuario->id, [
            'tipo' => 'venta',
            'monto_nio' => '1900.00',
            'diferencial_costo' => '50.00',
        ]);
    }

    public function test_una_operacion_rechazada_no_deja_fila_ni_operacion(): void
    {
        $caja = $this->bankCash(100);

        $this->operar('compra', 200, 37, $caja->id)->assertSessionHasErrors('error');

        $this->assertSame(0, OperacionCambio::count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'cambio.operar')->count());
    }

    public function test_si_la_bitacora_falla_la_operacion_se_revierte_completa(): void
    {
        $caja = $this->bankCash(10000);
        $asientos = DB::table('asientos_contables')->count();
        $this->fallarLaBitacora();

        $this->operar('compra', 200, 37, $caja->id)->assertSessionHasErrors('error');

        $this->assertSame(0, OperacionCambio::count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count());
        $this->assertSame(0, DB::table('saldos_moneda')->where('ubicacion_id', $caja->id)->count(), 'Ningún saldo de divisas queda tocado.');
    }
}
