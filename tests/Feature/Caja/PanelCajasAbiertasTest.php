<?php

namespace Tests\Feature\Caja;

use App\Models\SesionCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 1d del arqueo (2026-12-22): Álvaro ve en el panel el efectivo esperado de cada caja abierta (mismo cálculo del
 * cierre); el contador, que también entra al panel, no lo ve.
 */
class PanelCajasAbiertasTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // caja de Álvaro abierta con C$ 5,000
        $this->prepararInventarioParaVender();
        $this->postJson('/sales', [
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar', 'clave_envio' => (string) Str::uuid(),
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]],
        ])->assertStatus(201);
        $recepcion = $this->crearUsuario('recep-panel@t.com', 'recepcion', 'Recepción / Caja', ['name' => 'Cajera Panel']);
        SesionCaja::create(['user_id' => $recepcion->id, 'monto_apertura' => 750, 'estado' => 'abierta', 'fecha_apertura' => now()]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    public function test_alvaro_ve_el_esperado_de_cada_caja_abierta(): void
    {
        $r = $this->actingAs($this->alvaro)->get('/')->assertOk();

        $r->assertSee('Efectivo esperado en cajas abiertas')->assertSee('data-cajas-abiertas', false);
        $r->assertSee('C$ 6,000.00')->assertSee('C$ 750.00')->assertSee('Cajera Panel');
        $this->assertCount(2, $r->viewData('cajasAbiertas'));
    }

    public function test_el_contador_no_ve_el_esperado_de_las_cajas(): void
    {
        $contador = $this->crearUsuario('contador-panel@t.com', 'contador', 'Contador');

        $r = $this->actingAs($contador)->get('/')->assertOk();

        $r->assertDontSee('Efectivo esperado en cajas abiertas')->assertDontSee('data-cajas-abiertas', false);
        $this->assertNull($r->viewData('cajasAbiertas'));
    }

    public function test_los_roles_operativos_no_entran_al_panel(): void
    {
        foreach ([['admin', 'Administrador'], ['recepcion', 'Recepción / Caja'], ['estilista', 'Estilista']] as [$rol, $nombre]) {
            $u = $this->crearUsuario("{$rol}-panel@t.com", $rol, $nombre);
            $this->actingAs($u)->get('/')->assertDontSee('Efectivo esperado en cajas abiertas');
        }
    }
}
