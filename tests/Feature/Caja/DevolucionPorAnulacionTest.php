<?php

namespace Tests\Feature\Caja;

use App\Models\BitacoraAccion;
use App\Models\MovimientoCaja;
use App\Models\Servicio;
use App\Models\SesionCaja;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Support\EscenarioOperaciones;
use Tests\Support\FondosDeOrigen;
use Tests\TestCase;

/**
 * Fase 3, commit 16: al anular una venta pagada en efectivo, los córdobas vuelven al cliente desde una caja con fondos.
 * Si la caja del cobro sigue abierta, sale de ella (la anulación ya retira el cobro de su esperado: no hay movimiento),
 * pero se exige que tenga ese efectivo. Si ya cerró, sale de una caja abierta (la elegida, la del cajero original o la
 * de quien anula) como salida `devolucion_anulacion`. Sin caja o sin fondos, no se anula. Antes: con la caja cerrada,
 * ninguna caja abierta registraba la devolución y el arqueo siguiente quedaba con un faltante sin explicación.
 */
class DevolucionPorAnulacionTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones, FondosDeOrigen;

    private const PIN = '4826';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // 2026-11-20, Álvaro con caja abierta: C$ 5,000
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN)]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    /** Servicio sin fórmula (anulación documentada V2) cobrado en efectivo: C$ 1,300. */
    private function venderEnEfectivo(): int
    {
        config(['salon.inventory_fractional_v2' => true]);
        $corte = Servicio::create(['name' => 'Corte sin insumos', 'price' => 1300, 'duration' => 30, 'is_active' => true]);

        return $this->vender(['cart' => [['id' => $corte->id, 'precio_c' => 1300, 'quantity' => 1, 'type' => 'servicio']],
            'discount' => 0, 'action' => 'pagar', 'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]]]);
    }

    private function anular(int $ventaId, array $extra = [])
    {
        return $this->post('/ventas/'.$ventaId.'/anular', $extra + ['motivo' => 'Cobro duplicado de prueba', 'pin_supervisor' => self::PIN,
            'inventory_intent' => 'sin_restitucion', 'execution_declaration' => 'prestada', 'execution_reference' => 'CONST-16',
            'execution_description' => 'Atención constatada en la prueba', 'execution_verified_on' => today()->toDateString(), 'execution_confirmed' => '1']);
    }

    private function cerrar(SesionCaja $caja): void
    {
        $caja->forceFill(['estado' => 'cerrada', 'fecha_cierre' => now()])->save();
    }

    public function test_con_la_caja_del_cobro_abierta_sale_de_ella_sin_movimiento_adicional(): void
    {
        $id = $this->venderEnEfectivo();
        $this->assertEquals(6300, $this->esperadoNio($this->caja));

        $this->anular($id)->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_ANULADA, Venta::findOrFail($id)->status);
        $this->assertEquals(5000, $this->esperadoNio($this->caja));
        $this->assertSame(0, MovimientoCaja::count(), 'La exclusión del cobro ya es la devolución: no se descuenta dos veces.');
    }

    public function test_con_la_caja_del_cobro_abierta_pero_sin_ese_efectivo_no_se_anula(): void
    {
        $id = $this->venderEnEfectivo();
        MovimientoCaja::create(['sesion_caja_id' => $this->caja->id, 'moneda' => 'NIO', 'sentido' => 'salida', 'monto' => 5500,
            'tipo' => 'gasto', 'user_id' => $this->alvaro->id, 'fecha' => now()]);           // quedan C$ 800

        $this->anular($id)->assertSessionHas('error', 'Efectivo insuficiente en la caja #'.$this->caja->id
            .' para devolver C$ 1,300.00 al cliente: disponible C$ 800.00. No se anuló la factura.');

        $this->assertSame(Venta::ESTADO_PAGADA, Venta::findOrFail($id)->status);
        $this->assertEquals(800, $this->esperadoNio($this->caja));
    }

    public function test_con_la_caja_del_cobro_cerrada_sale_de_la_caja_abierta_de_quien_anula(): void
    {
        $id = $this->venderEnEfectivo();
        $this->cerrar($this->caja);
        $nueva = SesionCaja::create(['user_id' => $this->alvaro->id, 'monto_apertura' => 3000, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->anular($id)->assertSessionHasNoErrors()->assertSessionHas('success');

        $salida = MovimientoCaja::where('documento_tipo', 'venta')->where('documento_id', $id)->sole();
        $this->assertSame([$nueva->id, 'salida', 'devolucion_anulacion', 1300.0],
            [(int) $salida->sesion_caja_id, $salida->sentido, $salida->tipo, (float) $salida->monto]);
        $this->assertEquals(1700, $this->esperadoNio($nueva));
        $this->assertNotNull($salida->asiento_contable_id, 'Ligada al asiento REV- de la venta.');
        $fila = BitacoraAccion::where('accion', 'venta.anular')->where('documento_id', $id)->sole();
        $this->assertEquals([['caja_id' => $nueva->id, 'monto' => 1300.0, 'misma_caja' => false]], $fila->despues['devoluciones_efectivo']);
    }

    public function test_con_la_caja_del_cobro_cerrada_usa_la_caja_elegida_y_exige_fondos(): void
    {
        $id = $this->venderEnEfectivo();
        $this->cerrar($this->caja);
        $pobre = $this->cajaAbierta('recepcion-16a@t.com', 500);
        $surtida = $this->cajaAbierta('recepcion-16b@t.com', 4000);

        $this->anular($id, ['caja_devolucion_id' => $pobre->id])->assertSessionHas('error', 'Efectivo insuficiente en la caja #'.$pobre->id
            .' para devolver C$ 1,300.00 al cliente: disponible C$ 500.00. No se anuló la factura.');
        $this->assertSame(Venta::ESTADO_PAGADA, Venta::findOrFail($id)->status);

        $this->anular($id, ['caja_devolucion_id' => $surtida->id])->assertSessionHasNoErrors();
        $this->assertEquals(2700, $this->esperadoNio($surtida));
        $this->assertEquals(500, $this->esperadoNio($pobre));
    }

    public function test_con_la_caja_del_cobro_cerrada_y_ninguna_abierta_no_se_anula(): void
    {
        $id = $this->venderEnEfectivo();
        $this->cerrar($this->caja);

        $this->anular($id)->assertSessionHas('error', 'La caja donde se cobró la factura #'.$id.' ya cerró y su efectivo pasó al turno siguiente. '
            .'Elija una caja abierta de donde devolver C$ 1,300.00 al cliente. No se anuló la factura.');

        $this->assertSame(Venta::ESTADO_PAGADA, Venta::findOrFail($id)->status);
        $this->assertSame(0, MovimientoCaja::count());
    }
}
