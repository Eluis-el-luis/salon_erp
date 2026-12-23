<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\CuentaPorPagar;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ComprobacionBitacoraOperacion;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * POST /cuentas-por-pagar/abonar: cada abono deja UNA fila (`cxp.abono`) en la transacción de PagoProveedorService, con el
 * importe en NIO, la forma de pago, el saldo antes y después y el enlace al pago, la CxP, la factura y el asiento. Un abono
 * rechazado no deja fila; si la bitácora falla, el abono se revierte completo.
 */
class CxpAbonoBitacoraTest extends TestCase
{
    use ComprobacionBitacoraOperacion, DatabaseTransactions, EscenarioOperaciones;

    private CuentaPorPagar $cxp;

    private int $facturaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        $this->crearShampoo();
        $factura = $this->comprar([['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 100]]); // C$ 1000 a crédito
        $this->facturaId = (int) $factura->id;
        $this->cxp = CuentaPorPagar::findOrFail($factura->cuenta_por_pagar_id);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function abonar(float $monto, string $forma = 'efectivo')
    {
        // Fase 3 (dato de entrada): el abono por banco indica la cuenta bancaria de origen, con fondos.
        $cuenta = $forma === 'banco' ? \App\Models\CuentaBancaria::create([
            'banco_id' => \App\Models\Banco::firstOrCreate(['codigo' => 'LAFISE'], ['nombre' => 'LAFISE', 'activo' => true])->id,
            'numero_cuenta' => 'LAF-CXP-'.uniqid(), 'tipo_cuenta' => 'Corriente', 'moneda_id' => \App\Models\Moneda::idPorCodigo('NIO'),
            'cuenta_contable_id' => \App\Models\CuentaContable::where('codigo', '1.1.2.1')->value('id'), 'saldo_actual' => 5000, 'activa' => true,
        ]) : null;

        return $this->post('/cuentas-por-pagar/abonar', [
            'cuenta_por_pagar_id' => $this->cxp->id, 'monto' => $monto, 'forma_pago' => $forma,
        ] + ($cuenta ? ['cuenta_bancaria_id' => $cuenta->id] : []));
    }

    public function test_un_abono_parcial_deja_una_fila_con_saldos_pago_y_asiento(): void
    {
        $this->abonar(400)->assertSessionHas('success');

        $pago = DB::table('pagos_proveedor')->where('cuenta_por_pagar_id', $this->cxp->id)->sole();
        $fila = $this->filasDe('cxp.abono')->sole();
        $this->assertFilaDeOperacion($fila, 'pago_proveedor', (int) $pago->id, '400.00', 'NIO', null, $this->alvaro->id, [
            'cuenta_por_pagar_id' => (int) $this->cxp->id, 'factura_compra_id' => $this->facturaId, 'forma_pago' => 'efectivo',
            'saldo_anterior' => '1000.00', 'saldo_nuevo' => '600.00', 'estado' => 'parcial', 'proveedor_id' => (int) $this->proveedor->id,
        ]);
        $this->assertSame('PXP-PAGO-'.$pago->id, $fila->despues['asiento']);
        $this->assertSame(1, DB::table('asientos_contables')->where('numero_asiento', $fila->despues['asiento'])->count(), 'El asiento enlazado existe.');
        $this->assertSame('contable', $fila->ambito);
        $this->assertNull($fila->motivo, 'El motivo solo se exige al anular, revertir o ajustar.');
    }

    public function test_el_pago_final_por_banco_deja_la_cuenta_pagada_en_la_fila(): void
    {
        $this->abonar(400)->assertSessionHas('success');
        $this->abonar(600, 'banco')->assertSessionHas('success');

        $filas = $this->filasDe('cxp.abono');
        $this->assertCount(2, $filas, 'Una fila por abono.');
        $ultima = $filas->last();
        $this->assertSame('banco', $ultima->despues['forma_pago']);
        $this->assertSame('600.00', $ultima->despues['saldo_anterior']);
        $this->assertSame('0.00', $ultima->despues['saldo_nuevo']);
        $this->assertSame('pagada', $ultima->despues['estado']);
    }

    public function test_un_abono_que_supera_el_saldo_no_deja_fila_ni_pago(): void
    {
        $this->abonar(1500)->assertSessionHasErrors('error');

        $this->assertSame(0, BitacoraAccion::where('accion', 'cxp.abono')->count());
        $this->assertSame(0, DB::table('pagos_proveedor')->where('cuenta_por_pagar_id', $this->cxp->id)->count());
    }

    public function test_un_abono_invalido_no_deja_fila(): void
    {
        $this->abonar(0)->assertSessionHasErrors('monto');
        $this->abonar(-5)->assertSessionHasErrors('monto');

        $this->assertSame(0, BitacoraAccion::where('accion', 'cxp.abono')->count());
    }

    public function test_si_la_bitacora_falla_el_abono_se_revierte_completo(): void
    {
        $asientos = DB::table('asientos_contables')->count();
        $this->fallarLaBitacora();

        $this->abonar(400)->assertSessionHasErrors('error');

        $cxp = $this->cxp->fresh();
        $this->assertSame('1000.00', number_format((float) $cxp->saldo_pendiente, 2, '.', ''), 'El saldo no baja.');
        $this->assertSame('pendiente', $cxp->estado);
        $this->assertSame(0, DB::table('pagos_proveedor')->where('cuenta_por_pagar_id', $this->cxp->id)->count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count(), 'El asiento PXP-PAGO se revierte.');
    }
}
