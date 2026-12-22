<?php

namespace Tests\Feature\Caja;

use App\Models\MovimientoCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 1c del arqueo (2026-12-22): tras enviar el conteo (nunca antes) se muestra el desglose NIO y USD del cierre
 * —apertura, ventas, vueltos, cobros, entradas y salidas por tipo, retenido, esperado, contado y diferencia— y se
 * guarda en cash_sessions.desglose_cierre para el historial.
 */
class ArqueoDesgloseCierreTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    private const PIN_ALVARO = '4826';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        $this->prepararInventarioParaVender();
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN_ALVARO)]);
        $this->shampoo->update(['precio_c' => 500]);
        $this->caja->update(['monto_apertura' => 1000]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function turno(): void
    {
        // Venta de 500 pagada con 700: ventas +700, vueltos −200
        $this->postJson('/sales', [
            'cart' => [['id' => $this->shampoo->id, 'precio_c' => 500, 'quantity' => 1, 'type' => 'producto_venta']],
            'discount' => 0, 'action' => 'pagar', 'clave_envio' => (string) Str::uuid(),
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 700, 'tasa' => 1]],
        ])->assertStatus(201);
        // Compra de USD 10 a 37: −370 NIO, +10 USD
        $this->post('/mesa-cambio/operar', [
            'tipo' => 'compra', 'monto_usd' => 10, 'tasa_aplicada' => 37, 'tasa_oficial' => 37,
            'origen_tipo' => 'sesion', 'origen_id' => $this->caja->id, 'destino_tipo' => 'sesion', 'destino_id' => $this->caja->id,
        ])->assertSessionHasNoErrors();
        // Una salida de caja por tipo
        MovimientoCaja::create(['sesion_caja_id' => $this->caja->id, 'moneda' => 'NIO', 'sentido' => 'salida', 'monto' => 30, 'tipo' => 'gasto', 'user_id' => $this->alvaro->id]);
    }

    public function test_antes_del_conteo_la_pantalla_no_muestra_el_desglose(): void
    {
        $this->turno();

        $this->get('/caja/arqueo')->assertOk()->assertDontSee('data-desglose-cierre', false)->assertDontSee('Desglose del cierre');
    }

    public function test_al_cerrar_guarda_y_muestra_el_desglose_por_moneda(): void
    {
        $this->turno();

        $respuesta = $this->post('/caja/cerrar', ['monto_fisico' => 1080, 'monto_fisico_usd' => 10, 'motivo' => 'Faltan veinte córdobas', 'pin_supervisor' => self::PIN_ALVARO]);
        $respuesta->assertSessionHasNoErrors()->assertSessionHas('desglose_sesion_id', $this->caja->id);

        $d = $this->caja->fresh()->desglose_cierre;
        $this->assertIsArray($d);
        $this->assertEquals(1000, $d['nio']['lineas']['apertura']);
        $this->assertEquals(700, $d['nio']['lineas']['ventas_efectivo']);
        $this->assertEquals(-200, $d['nio']['lineas']['vueltos']);
        $this->assertEquals(0, $d['nio']['lineas']['cobros_credito']);
        $this->assertEquals(-370, $d['nio']['lineas']['cambio_compras_usd']);
        $this->assertEquals(-30, $d['nio']['lineas']['salida:gasto']);
        $this->assertEquals(1100, $d['nio']['esperado']);
        $this->assertEquals(round(array_sum($d['nio']['lineas']), 2), $d['nio']['esperado'], 'Las líneas suman el esperado.');
        $this->assertEquals(1080, $d['nio']['contado']);
        $this->assertEquals(-20, $d['nio']['diferencia']);
        $this->assertEquals(0, $d['nio']['retenido']);

        $this->assertEquals(10, $d['usd']['lineas']['cambio_compras_usd']);
        $this->assertEquals(0, $d['usd']['lineas']['ajustes']);
        $this->assertEquals(10, $d['usd']['esperado']);
        $this->assertEquals(10, $d['usd']['contado']);
        $this->assertEquals(0, $d['usd']['diferencia']);

        // Después del cierre la pantalla muestra el desglose del turno recién cerrado y el historial lo conserva.
        $this->withSession(['desglose_sesion_id' => $this->caja->id])->get('/caja/arqueo')->assertOk()
            ->assertSee('Desglose del cierre del turno #'.$this->caja->id)
            ->assertSee('Ventas en efectivo')->assertSee('Vueltos entregados')->assertSee('Salida: gasto')->assertSee('C$ 1,100.00');
        $this->get('/caja/arqueo')->assertOk()->assertSee('Ver desglose del cierre');
    }

    public function test_un_conteo_con_diferencia_sin_motivo_no_cierra_ni_muestra_el_desglose(): void
    {
        $this->turno();

        $this->post('/caja/cerrar', ['monto_fisico' => 1080, 'monto_fisico_usd' => 10, 'pin_supervisor' => self::PIN_ALVARO])
            ->assertSessionHasErrors('motivo')->assertSessionMissing('desglose_sesion_id');
        $this->assertNull($this->caja->fresh()->desglose_cierre);
    }
}
