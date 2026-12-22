<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\TipoCambio;
use App\Models\Usuario;
use Carbon\Carbon;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * POST /mesa-cambio/tasa-oficial: la tasa oficial del dia alimenta el diferencial de toda la mesa de cambio. Cada
 * registro deja quien la fijo, cuando y que tasa regia antes (accion `tasa.oficial`), en la misma transaccion.
 */
class TasaOficialBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2032-08-25 10:00:00');
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'TO '.$role, 'email' => uniqid('to'.$role).'@to.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'TO '.$role])->id, 'is_active' => true,
        ]);
    }

    private function cuerpo(array $extra = []): array
    {
        return array_replace(['fecha' => '2032-08-25', 'tasa_compra' => 36.5, 'tasa_venta' => 36.9], $extra);
    }

    public function test_registrar_la_tasa_deja_la_fila_con_quien_cuando_y_la_tasa_anterior(): void
    {
        $actor = $this->usuario('admin');

        $this->actingAs($actor)->post('/mesa-cambio/tasa-oficial', $this->cuerpo())->assertSessionHasNoErrors()->assertSessionHas('success');
        $primera = TipoCambio::whereDate('fecha', '2032-08-25')->sole();
        $fila = BitacoraAccion::where('accion', 'tasa.oficial')->where('documento_id', $primera->id)->sole();
        $this->assertSame($actor->id, $fila->usuario_id);
        $this->assertNull($fila->antes, 'No habia tasa ese dia.');
        $this->assertEquals(36.5, $fila->despues['tasa_compra']);
        $this->assertEquals(36.9, $fila->despues['tasa_venta']);
        $this->assertNull($fila->motivo, 'El motivo es opcional.');
        $this->assertSame('contable', $fila->ambito);

        // Corregirla el mismo dia: la vigente queda como "antes".
        $this->actingAs($actor)->post('/mesa-cambio/tasa-oficial', $this->cuerpo(['tasa_compra' => 36.6, 'tasa_venta' => 37.0, 'motivo' => 'Corrige el valor digitado'])) ->assertSessionHasNoErrors();
        $segunda = TipoCambio::whereDate('fecha', '2032-08-25')->orderByDesc('id')->first();
        $this->assertNotSame($primera->id, $segunda->id);
        $fila2 = BitacoraAccion::where('accion', 'tasa.oficial')->where('documento_id', $segunda->id)->sole();
        $this->assertEquals(36.5, $fila2->antes['tasa_compra']);
        $this->assertEquals(36.6, $fila2->despues['tasa_compra']);
        $this->assertSame('Corrige el valor digitado', $fila2->motivo);
    }

    public function test_una_tasa_invalida_no_deja_tasa_ni_fila(): void
    {
        $actor = $this->usuario('admin');

        $this->actingAs($actor)->post('/mesa-cambio/tasa-oficial', $this->cuerpo(['tasa_compra' => 0]))->assertSessionHasErrors('tasa_compra');
        $this->actingAs($actor)->post('/mesa-cambio/tasa-oficial', $this->cuerpo(['fecha' => '2032-08-26']))->assertSessionHasErrors('fecha');

        $this->assertSame(0, TipoCambio::whereDate('fecha', '>=', '2032-08-25')->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'tasa.oficial')->count());
    }

    public function test_si_la_bitacora_falla_no_queda_la_tasa(): void
    {
        $actor = $this->usuario('admin');
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->actingAs($actor)->post('/mesa-cambio/tasa-oficial', $this->cuerpo())->assertSessionHasErrors('error');

        $this->assertSame(0, TipoCambio::whereDate('fecha', '2032-08-25')->count());
    }

    public function test_roles_de_la_mesa_de_cambio_pueden_y_los_demas_no(): void
    {
        foreach (['recepcion', 'contador', 'admin', 'alvaro'] as $rol) {
            $this->actingAs($this->usuario($rol))->post('/mesa-cambio/tasa-oficial', $this->cuerpo())->assertSessionHasNoErrors();
        }
        $this->assertSame(4, BitacoraAccion::where('accion', 'tasa.oficial')->count());

        $this->actingAs($this->usuario('estilista'))->post('/mesa-cambio/tasa-oficial', $this->cuerpo(['tasa_compra' => 40]))->assertForbidden();
        $this->assertSame(4, BitacoraAccion::where('accion', 'tasa.oficial')->count());
    }
}
