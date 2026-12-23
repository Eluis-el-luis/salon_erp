<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ComprobacionBitacoraOperacion;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * POST /sales, POST /sales/bill-appointment y POST /ventas/{id}/cobrar: cada venta y cada cobro dejan UNA fila
 * (`venta.crear`, `venta.cobrar`) en la misma transaccion, con el total en NIO, la tasa solo si hubo USD, los pagos y el
 * enlace a la venta. La cotizacion no mueve nada y no deja fila. Una venta rechazada no deja fila.
 */
class VentaBitacoraTest extends TestCase
{
    use ComprobacionBitacoraOperacion, DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        $this->prepararInventarioParaVender();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    public function test_una_venta_en_efectivo_deja_una_fila_con_total_pagos_y_documento(): void
    {
        $id = $this->vender([
            'cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]],
        ]);

        $filas = $this->filasDe('venta.crear');
        $this->assertCount(1, $filas, 'Una fila por operación.');
        $this->assertFilaDeOperacion($filas[0], 'venta', $id, '1300.00', 'NIO', null, $this->alvaro->id, [
            'estado' => 'pagada', 'origen' => 'pos', 'retenida' => false, 'subtotal' => '1300.00', 'descuento' => '0.00',
        ]);
        $this->assertCount(1, $filas[0]->despues['pagos']);
        $this->assertSame('efectivo', $filas[0]->despues['pagos'][0]['metodo']);
        $this->assertSame('1300.00', $filas[0]->despues['pagos'][0]['valor_nio']);
        $this->assertSame('contable', $filas[0]->ambito);
        $this->assertNull($filas[0]->motivo, 'El motivo solo se exige al anular, revertir o ajustar.');
    }

    public function test_una_venta_cobrada_en_usd_guarda_la_tasa_y_el_valor_nio_de_cada_pago(): void
    {
        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'usd', 'monto' => 30, 'tasa' => 36.50]],
            'change_currency' => 'nio',
        ]);

        $fila = $this->filasDe('venta.crear')->sole();
        $this->assertFilaDeOperacion($fila, 'venta', $id, '1000.00', 'NIO', '36.500000', $this->alvaro->id);
        $this->assertSame('1095.00', $fila->despues['pagos'][0]['valor_nio']);
        $this->assertSame('vuelto', $fila->despues['pagos'][1]['tipo'], 'El vuelto queda en los pagos de la fila.');
    }

    public function test_una_venta_a_credito_deja_la_fila_sin_pagos_y_su_cobro_deja_otra(): void
    {
        $cliente = Cliente::create(['name' => 'Cliente Crédito']);
        $id = $this->vender([
            'cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'credito', 'client_id' => $cliente->id,
        ]);

        $venta = $this->filasDe('venta.crear')->sole();
        $this->assertFilaDeOperacion($venta, 'venta', $id, '1300.00', 'NIO', null, $this->alvaro->id, ['estado' => 'emitida', 'cliente_id' => (int) $cliente->id]);
        $this->assertSame([], $venta->despues['pagos']);

        $this->postJson("/ventas/{$id}/cobrar", [
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]],
        ])->assertOk();

        $cobro = $this->filasDe('venta.cobrar')->sole();
        $this->assertFilaDeOperacion($cobro, 'venta', $id, '1300.00', 'NIO', null, $this->alvaro->id, ['estado' => 'pagada', 'cobro_de_credito' => true]);
        $this->assertSame('1300.00', $cobro->despues['pagos'][0]['valor_nio']);
        $this->assertCount(1, $this->filasDe('venta.crear'), 'El cobro no duplica la fila de la venta.');
    }

    public function test_una_venta_de_recepcion_retenida_deja_la_fila_con_lo_solicitado(): void
    {
        $recepcion = $this->crearUsuario('recep-esc@t.com', 'recepcion', 'Recepción / Caja');
        DB::table('cash_sessions')->insert(['user_id' => $recepcion->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($recepcion);
        // Fase 2a (dato de entrada): un cobro BAC exige la cuenta bancaria asignada a BAC en córdobas, también al retener.
        $bac = \App\Models\CuentaBancaria::create([
            'banco_id' => \App\Models\Banco::firstOrCreate(['codigo' => 'BAC'], ['nombre' => 'BAC', 'activo' => true])->id,
            'numero_cuenta' => 'BAC-BITACORA', 'tipo_cuenta' => 'Corriente', 'moneda_id' => DB::table('monedas')->where('codigo', 'NIO')->value('id'),
            'cuenta_contable_id' => DB::table('cuentas_contables')->where('codigo', '1.1.2.2')->value('id'), 'saldo_actual' => 0, 'activa' => true,
        ]);
        DB::table('metodo_pago_cuentas')->insert(['metodo' => 'bac', 'moneda' => 'NIO', 'cuenta_bancaria_id' => $bac->id, 'created_at' => now(), 'updated_at' => now()]);

        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]],
        ]);

        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, Venta::find($id)->status);
        $fila = $this->filasDe('venta.crear')->sole();
        $this->assertFilaDeOperacion($fila, 'venta', $id, '1000.00', 'NIO', null, $recepcion->id, ['estado' => 'pendiente_aprobacion', 'retenida' => true]);
        $this->assertSame('bac', $fila->despues['pagos'][0]['metodo']);
    }

    public function test_una_cotizacion_no_mueve_nada_y_no_deja_fila(): void
    {
        $this->vender(['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'cotizar']);

        $this->assertSame(0, BitacoraAccion::where('accion', 'venta.crear')->count());
    }

    public function test_una_venta_rechazada_no_deja_fila(): void
    {
        $this->postJson('/sales', [
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'credito',
        ])->assertStatus(422);

        $this->assertSame(0, BitacoraAccion::where('accion', 'venta.crear')->count());
    }

    public function test_si_la_bitacora_falla_la_venta_se_revierte_completa(): void
    {
        $ventas = Venta::count();
        $asientos = DB::table('asientos_contables')->count();
        $stock = (float) DB::table('items')->where('id', $this->shampoo->id)->value('existencia_actual');
        $this->fallarLaBitacora();

        $this->postJson('/sales', [
            'cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]],
        ])->assertStatus(500);

        $this->assertSame($ventas, Venta::count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count());
        $this->assertSame($stock, (float) DB::table('items')->where('id', $this->shampoo->id)->value('existencia_actual'), 'El inventario no se descuenta.');
        $this->assertSame(0, DB::table('pagos')->count());
    }

    private function citaDeServicio(): Cita
    {
        $cliente = Cliente::create(['name' => 'Cliente cita '.uniqid()]);

        return Cita::create([
            'client_id' => $cliente->id, 'service_id' => $this->servicio->id,
            'appointment_date' => '2026-11-20 09:00:00', 'duration_minutes' => 60, 'status' => 'pendiente',
        ]);
    }

    public function test_facturar_una_cita_deja_la_fila_de_la_venta_con_su_origen(): void
    {
        $cita = $this->citaDeServicio();

        $this->postJson('/sales/bill-appointment/'.$cita->id, [
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]],
        ])->assertOk();

        $venta = Venta::where('appointment_id', $cita->id)->sole();
        $fila = $this->filasDe('venta.crear')->sole();
        $this->assertFilaDeOperacion($fila, 'venta', (int) $venta->id, '1000.00', 'NIO', null, $this->alvaro->id, [
            'origen' => 'cita', 'retenida' => false, 'cita_id' => (int) $cita->id, 'estado' => 'pagada',
        ]);
    }

    public function test_si_la_bitacora_falla_la_factura_de_la_cita_se_revierte(): void
    {
        $cita = $this->citaDeServicio();
        $this->fallarLaBitacora();

        $this->postJson('/sales/bill-appointment/'.$cita->id, [
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]],
        ])->assertStatus(500);

        $this->assertSame(0, Venta::where('appointment_id', $cita->id)->count());
        $this->assertSame('pendiente', $cita->fresh()->status);
    }

    public function test_si_la_bitacora_falla_el_cobro_se_revierte_y_la_venta_sigue_emitida(): void
    {
        $cliente = Cliente::create(['name' => 'Cliente Crédito']);
        $id = $this->vender(['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'credito', 'client_id' => $cliente->id]);
        $this->fallarLaBitacora();

        $this->postJson("/ventas/{$id}/cobrar", [
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]],
        ])->assertStatus(500);

        $this->assertSame('emitida', DB::table('sales')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('pagos')->where('venta_id', $id)->count());
    }
}
