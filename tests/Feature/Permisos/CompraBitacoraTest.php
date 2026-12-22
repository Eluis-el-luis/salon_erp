<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\FacturaCompra;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ComprobacionBitacoraOperacion;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * POST /inventario/comprar y POST /compras/{id}/anular: cada compra y cada anulación dejan UNA fila (`compra.registrar`,
 * `compra.anular`) dentro de la transacción de CompraService, con el total en NIO y el enlace a la factura, su CxP y su
 * asiento. Anular exige motivo (ya lo valida el controlador; el servicio lo exige también por el catálogo).
 */
class CompraBitacoraTest extends TestCase
{
    use ComprobacionBitacoraOperacion, DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        $this->crearShampoo();
        $this->crearTinte();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    public function test_una_compra_a_credito_deja_una_fila_con_total_cxp_y_asiento(): void
    {
        $f = $this->comprar([
            ['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50, 'impuesto_porcentaje' => 15],
            ['id' => $this->tinte->id, 'cantidad' => 4, 'costo' => 200, 'impuesto_porcentaje' => 15],
        ]);

        $fila = $this->filasDe('compra.registrar')->sole();
        $this->assertFilaDeOperacion($fila, 'factura_compra', (int) $f->id, '1495.00', 'NIO', null, $this->alvaro->id, [
            'estado' => 'registrada', 'condicion_pago' => 'credito', 'retenida' => false, 'lineas' => 2,
            'proveedor_id' => (int) $this->proveedor->id, 'impuestos' => '195.00', 'subtotal' => '1300.00',
        ]);
        $this->assertSame((int) $f->cuenta_por_pagar_id, $fila->despues['cuenta_por_pagar_id']);
        $this->assertSame((int) $f->asiento_contable_id, $fila->despues['asiento_contable_id']);
        $this->assertSame('contable', $fila->ambito);
        $this->assertNull($fila->motivo, 'El motivo solo se exige al anular, revertir o ajustar.');
    }

    public function test_una_compra_de_contado_guarda_el_metodo_y_no_tiene_cxp(): void
    {
        $f = $this->comprar(
            [['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]],
            ['condicion_pago' => 'contado', 'metodo_pago_contado' => 'efectivo'],
        );

        $fila = $this->filasDe('compra.registrar')->sole();
        $this->assertFilaDeOperacion($fila, 'factura_compra', (int) $f->id, '500.00', 'NIO', null, $this->alvaro->id, [
            'condicion_pago' => 'contado', 'metodo_pago_contado' => 'efectivo',
        ]);
        $this->assertNull($fila->despues['cuenta_por_pagar_id']);
    }

    public function test_la_compra_de_un_admin_deja_la_fila_con_el_mismo_estado_que_la_respuesta(): void
    {
        $this->actingAs($this->crearUsuario('admin-compra@t.com', 'admin', 'Administrador'));

        $r = $this->postJson('/inventario/comprar', [
            'provider_id' => $this->proveedor->id, 'condicion_pago' => 'credito',
            'articulos' => [['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]],
        ])->assertStatus(201);

        $retenida = (bool) $r->json('pendiente_aprobacion');
        $fila = $this->filasDe('compra.registrar')->sole();
        $this->assertSame($retenida, $fila->despues['retenida']);
        $this->assertSame($retenida ? 'pendiente_aprobacion' : 'registrada', $fila->despues['estado']);
        $this->assertSame((int) $r->json('factura_id'), (int) $fila->documento_id);
    }

    public function test_una_compra_retenida_por_la_bandera_no_toca_inventario_pero_deja_su_fila(): void
    {
        $r = $this->postJson('/inventario/comprar', [
            'provider_id' => $this->proveedor->id, 'condicion_pago' => 'credito', 'requiere_aprobacion' => true,
            'articulos' => [['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]],
        ])->assertStatus(201);

        $this->assertTrue((bool) $r->json('pendiente_aprobacion'));
        $this->assertSame(0.0, (float) DB::table('items')->where('id', $this->shampoo->id)->value('existencia_actual'));
        $fila = $this->filasDe('compra.registrar')->sole();
        $this->assertFilaDeOperacion($fila, 'factura_compra', (int) $r->json('factura_id'), '500.00', 'NIO', null, $this->alvaro->id, [
            'estado' => 'pendiente_aprobacion', 'retenida' => true,
        ]);
        $this->assertNull($fila->despues['asiento_contable_id']);
    }

    public function test_una_compra_rechazada_por_validacion_no_deja_fila(): void
    {
        $this->postJson('/inventario/comprar', [
            'provider_id' => $this->proveedor->id, 'condicion_pago' => 'credito', 'articulos' => [],
        ])->assertStatus(422);

        $this->assertSame(0, BitacoraAccion::where('accion', 'compra.registrar')->count());
    }

    public function test_si_la_bitacora_falla_la_compra_se_revierte_completa(): void
    {
        $facturas = FacturaCompra::count();
        $asientos = DB::table('asientos_contables')->count();
        $this->fallarLaBitacora();

        $this->postJson('/inventario/comprar', [
            'provider_id' => $this->proveedor->id, 'condicion_pago' => 'credito',
            'articulos' => [['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]],
        ])->assertStatus(422); // el controlador atrapa la excepción y responde 422 con el error

        $this->assertSame($facturas, FacturaCompra::count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count());
        $this->assertSame(0.0, (float) DB::table('items')->where('id', $this->shampoo->id)->value('existencia_actual'), 'El stock no entra.');
        $this->assertSame(0, DB::table('stock_ledger_entries')->where('item_id', $this->shampoo->id)->count());
        $this->assertSame(0, DB::table('cuentas_por_pagar')->count());
    }

    public function test_anular_una_compra_deja_una_fila_con_el_motivo(): void
    {
        $f = $this->comprar([['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]]);

        $this->post(route('compras.anular', $f->id), ['motivo' => 'Compra duplicada por error'])->assertSessionHas('success');

        $fila = $this->filasDe('compra.anular')->sole();
        $this->assertFilaDeOperacion($fila, 'factura_compra', (int) $f->id, '500.00', 'NIO', null, $this->alvaro->id, ['estado' => 'anulada']);
        $this->assertSame('Compra duplicada por error', $fila->motivo);
        $this->assertSame(1, $this->filasDe('compra.registrar')->count(), 'La anulación no borra ni duplica la fila de la compra.');
    }

    public function test_anular_sin_motivo_no_cambia_nada_ni_deja_fila(): void
    {
        $f = $this->comprar([['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]]);

        $this->post(route('compras.anular', $f->id), ['motivo' => ''])->assertSessionHasErrors('motivo');

        $this->assertSame('registrada', $f->fresh()->estado);
        $this->assertSame(0, BitacoraAccion::where('accion', 'compra.anular')->count());
    }

    public function test_si_la_bitacora_falla_la_anulacion_se_revierte_y_la_compra_sigue_registrada(): void
    {
        $f = $this->comprar([['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]]);
        $stock = (float) DB::table('items')->where('id', $this->shampoo->id)->value('existencia_actual');
        $this->fallarLaBitacora();

        $this->post(route('compras.anular', $f->id), ['motivo' => 'Compra duplicada por error'])->assertSessionHasErrors('error');

        $this->assertSame('registrada', $f->fresh()->estado);
        $this->assertSame($stock, (float) DB::table('items')->where('id', $this->shampoo->id)->value('existencia_actual'));
        $this->assertSame(0, DB::table('asientos_contables')->where('numero_asiento', 'like', 'REINV-COM%')->count());
        $this->assertSame('pendiente', DB::table('cuentas_por_pagar')->where('purchase_invoice_id', $f->id)->value('estado'));
    }
}
