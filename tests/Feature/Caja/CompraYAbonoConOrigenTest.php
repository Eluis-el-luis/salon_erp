<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\CuentaPorPagar;
use App\Models\FacturaCompra;
use App\Models\MovimientoBancario;
use App\Models\MovimientoCaja;
use App\Models\PagoProveedor;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\EscenarioOperaciones;
use Tests\Support\FondosDeOrigen;
use Tests\TestCase;

/**
 * Fase 3, commit 13: la compra de contado y el abono a proveedores indican su caja o cuenta bancaria de origen, se
 * rechazan sin fondos y acreditan la cuenta contable del origen real. Antes: «banco» acreditaba 1.1.2.1 fijo sin mover
 * ningún saldo, y el efectivo no salía de ninguna caja. La anulación de una compra de contado devuelve el dinero al mismo
 * origen.
 */
class CompraYAbonoConOrigenTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones, FondosDeOrigen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // 2026-11-20, Álvaro con caja abierta: C$ 5,000
        $this->crearShampoo();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    /** 10 shampoo a C$ 100: total C$ 1,000 sin IVA. */
    private function compraContado(array $extra = [])
    {
        return $this->postJson('/inventario/comprar', $extra + [
            'provider_id' => $this->proveedor->id, 'condicion_pago' => 'contado', 'metodo_pago_contado' => 'efectivo',
            'articulos' => [['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 100]],
        ]);
    }

    private function asientoCompra(FacturaCompra $f): AsientoContable
    {
        return AsientoContable::where('numero_asiento', 'COM-'.str_pad($f->id, 5, '0', STR_PAD_LEFT))->sole();
    }

    private function asientoAnulacion(FacturaCompra $f): AsientoContable
    {
        return AsientoContable::where('numero_asiento', 'REINV-COM-'.str_pad($f->id, 4, '0', STR_PAD_LEFT))->sole();
    }

    public function test_compra_de_contado_en_efectivo_sale_de_la_caja_de_quien_compra(): void
    {
        $f = FacturaCompra::findOrFail($this->compraContado()->assertStatus(201)->json('factura_id'));

        $this->assertEquals(1000, $this->salidaDeCaja('factura_compra', $f->id)->monto);
        $this->assertSame($this->caja->id, (int) $this->salidaDeCaja('factura_compra', $f->id)->sesion_caja_id);
        $this->assertEquals(4000, $this->esperadoNio($this->caja));
        $this->assertContains(['1.1.1', 0.0, 1000.0], $this->lineasAsiento($this->asientoCompra($f)->id));
    }

    public function test_compra_de_contado_por_banco_sale_de_la_cuenta_elegida_y_acredita_su_cuenta(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 2500);

        $f = FacturaCompra::findOrFail($this->compraContado(['metodo_pago_contado' => 'banco', 'cuenta_bancaria_id' => $bac->id])->assertStatus(201)->json('factura_id'));

        $this->assertEquals(1500, $bac->fresh()->saldo_actual);
        $this->assertEquals(1000, $this->retiroBancario('factura_compra', $f->id)->monto);
        // Antes: HABER 1.1.2.1 (LAFISE fijo) sin tocar el saldo de ninguna cuenta.
        $this->assertContains(['1.1.2.2', 0.0, 1000.0], $this->lineasAsiento($this->asientoCompra($f)->id));
        $this->assertEquals(5000, $this->esperadoNio($this->caja));
    }

    public function test_compra_de_contado_sin_fondos_o_sin_cuenta_se_rechaza_sin_efectos(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 300);

        $this->compraContado(['metodo_pago_contado' => 'banco'])->assertStatus(422)
            ->assertJson(['error' => 'Indique la cuenta bancaria de la que sale el dinero. No se registró nada.']);
        $this->compraContado(['metodo_pago_contado' => 'banco', 'cuenta_bancaria_id' => $bac->id])->assertStatus(422)
            ->assertJson(['error' => 'Fondos insuficientes en la cuenta '.$bac->etiqueta().': disponible C$ 300.00, se necesitan C$ 1,000.00. No se registró nada.']);
        $this->compraContado(['articulos' => [['id' => $this->shampoo->id, 'cantidad' => 60, 'costo' => 100]]])->assertStatus(422);

        $this->assertSame(0, FacturaCompra::count());
        $this->assertEquals(0, $this->shampoo->fresh()->existencia_actual);
        $this->assertEquals(300, $bac->fresh()->saldo_actual);
        $this->sinSalidas('factura_compra');
    }

    public function test_anular_una_compra_de_contado_devuelve_el_efectivo_a_la_misma_caja(): void
    {
        $f = FacturaCompra::findOrFail($this->compraContado()->assertStatus(201)->json('factura_id'));

        $this->post('/compras/'.$f->id.'/anular', ['motivo' => 'Factura duplicada'])->assertSessionHasNoErrors();

        $entrada = MovimientoCaja::where('documento_tipo', 'factura_compra')->where('sentido', 'entrada')->sole();
        $this->assertSame([$this->caja->id, 1000.0, $this->salidaDeCaja('factura_compra', $f->id)->id],
            [(int) $entrada->sesion_caja_id, (float) $entrada->monto, (int) $entrada->revierte_id]);
        $this->assertEquals(5000, $this->esperadoNio($this->caja));
        $this->assertContains(['1.1.1', 1000.0, 0.0], $this->lineasAsiento($this->asientoAnulacion($f)->id));
    }

    public function test_anular_una_compra_de_contado_por_banco_devuelve_a_la_misma_cuenta(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 2500);
        $f = FacturaCompra::findOrFail($this->compraContado(['metodo_pago_contado' => 'banco', 'cuenta_bancaria_id' => $bac->id])->json('factura_id'));

        $this->post('/compras/'.$f->id.'/anular', ['motivo' => 'Factura duplicada'])->assertSessionHasNoErrors();

        $this->assertEquals(2500, $bac->fresh()->saldo_actual);
        $this->assertSame(1, MovimientoBancario::where('modulo_origen', 'factura_compra')->where('tipo', 'deposito')->count());
        $this->assertContains(['1.1.2.2', 1000.0, 0.0], $this->lineasAsiento($this->asientoAnulacion($f)->id));
    }

    public function test_una_compra_retenida_de_contado_sale_al_aprobarla_del_origen_que_indica_quien_aprueba(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 2500);
        $f = app(CompraService::class)->registrarFactura(['provider_id' => $this->proveedor->id, 'condicion_pago' => 'contado',
            'metodo_pago_contado' => 'banco', 'requiere_aprobacion' => true,
            'articulos' => [['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 100]]], $this->alvaro->id);
        $this->assertEquals(2500, $bac->fresh()->saldo_actual, 'La retenida no mueve dinero.');

        app(CompraService::class)->aprobarFactura($f->id, $this->alvaro->id, ['cuenta_bancaria_id' => $bac->id]);

        $this->assertEquals(1500, $bac->fresh()->saldo_actual);
        $this->assertContains(['1.1.2.2', 0.0, 1000.0], $this->lineasAsiento($this->asientoCompra($f)->id));
    }

    public function test_abono_a_proveedor_en_efectivo_sale_de_la_caja(): void
    {
        $f = $this->comprar([['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 100]]);   // a crédito
        $cxp = CuentaPorPagar::findOrFail($f->cuenta_por_pagar_id);

        $this->post('/cuentas-por-pagar/abonar', ['cuenta_por_pagar_id' => $cxp->id, 'monto' => 400, 'forma_pago' => 'efectivo'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $pago = PagoProveedor::sole();
        $this->assertEquals(400, $this->salidaDeCaja('pago_proveedor', $pago->id)->monto);
        $this->assertEquals(4600, $this->esperadoNio($this->caja));
        $this->assertSame([['2.1.1', 400.0, 0.0], ['1.1.1', 0.0, 400.0]],
            $this->lineasAsiento(AsientoContable::where('numero_asiento', 'PXP-PAGO-'.$pago->id)->sole()->id));
    }

    public function test_abono_a_proveedor_por_banco_acredita_la_cuenta_elegida_y_sin_fondos_se_rechaza(): void
    {
        $f = $this->comprar([['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 100]]);
        $cxp = CuentaPorPagar::findOrFail($f->cuenta_por_pagar_id);
        $lafise = $this->cuentaBancaria('LAFISE', 'NIO', '1.1.2.1', 300);
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 900);

        $this->post('/cuentas-por-pagar/abonar', ['cuenta_por_pagar_id' => $cxp->id, 'monto' => 400, 'forma_pago' => 'banco', 'cuenta_bancaria_id' => $lafise->id])
            ->assertSessionHasErrors(['error' => 'Fondos insuficientes en la cuenta '.$lafise->etiqueta().': disponible C$ 300.00, se necesitan C$ 400.00. No se registró nada.']);
        $this->assertSame(0, PagoProveedor::count());
        $this->assertEquals(1000, $cxp->fresh()->saldo_pendiente);

        $this->post('/cuentas-por-pagar/abonar', ['cuenta_por_pagar_id' => $cxp->id, 'monto' => 400, 'forma_pago' => 'banco', 'cuenta_bancaria_id' => $bac->id])
            ->assertSessionHasNoErrors();
        $pago = PagoProveedor::sole();
        $this->assertEquals(500, $bac->fresh()->saldo_actual);
        $this->assertEquals(600, $cxp->fresh()->saldo_pendiente);
        $this->assertSame([['2.1.1', 400.0, 0.0], ['1.1.2.2', 0.0, 400.0]],
            $this->lineasAsiento(AsientoContable::where('numero_asiento', 'PXP-PAGO-'.$pago->id)->sole()->id));
        $this->assertEquals(300, $lafise->fresh()->saldo_actual);
    }
}
