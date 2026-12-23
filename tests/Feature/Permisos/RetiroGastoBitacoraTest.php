<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\CuentaContable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ComprobacionBitacoraOperacion;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * POST /retiros y POST /contabilidad/gasto: cada retiro del propietario y cada gasto contable dejan UNA fila
 * (`retiro.registrar`, `gasto.registrar`) en la transacción del controlador, con el importe, la moneda, el método de pago y
 * el enlace al documento y a su asiento. Una operación rechazada no deja fila; si la bitácora falla, todo se revierte.
 */
class RetiroGastoBitacoraTest extends TestCase
{
    use ComprobacionBitacoraOperacion, DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function retiro(array $extra = [])
    {
        return $this->post('/retiros', $extra + [
            'fecha' => '2026-11-20', 'monto' => 750, 'moneda' => 'nio', 'metodo_pago' => 'efectivo', 'concepto' => 'Retiro quincenal',
        ]);
    }

    private function cuentaGasto(): CuentaContable
    {
        return CuentaContable::where('codigo', 'like', '6.%')->where('permite_movimiento', true)->orderBy('codigo')->firstOrFail();
    }

    private function gasto(array $extra = [])
    {
        return $this->post('/contabilidad/gasto', $extra + [
            'descripcion' => 'Pago de servicio de agua', 'monto' => 320.5, 'cuenta_id' => $this->cuentaGasto()->id, 'metodo_pago' => 'efectivo',
        ]);
    }

    public function test_un_retiro_deja_una_fila_con_monto_metodo_asiento_y_documento(): void
    {
        $this->retiro()->assertSessionHas('success');

        $retiroId = (int) DB::table('retiros_propietario')->max('id');
        $fila = $this->filasDe('retiro.registrar')->sole();
        $this->assertFilaDeOperacion($fila, 'retiro_propietario', $retiroId, '750.00', 'NIO', null, $this->alvaro->id, [
            'metodo_pago' => 'efectivo', 'concepto' => 'Retiro quincenal', 'monto_asentado_nio' => '750.00',
        ]);
        $this->assertSame(1, DB::table('asientos_contables')->where('numero_asiento', $fila->despues['asiento'])->count(), 'El asiento enlazado existe.');
        $this->assertSame('contable', $fila->ambito);
        $this->assertNull($fila->motivo, 'El motivo solo se exige al anular, revertir o ajustar.');
    }

    public function test_un_retiro_por_banco_guarda_el_metodo(): void
    {
        // Fase 3 (dato de entrada): un retiro por banco indica la cuenta bancaria de origen, con fondos.
        $lafise = \App\Models\CuentaBancaria::create([
            'banco_id' => \App\Models\Banco::firstOrCreate(['codigo' => 'LAFISE'], ['nombre' => 'LAFISE', 'activo' => true])->id,
            'numero_cuenta' => 'LAF-RET-BIT', 'tipo_cuenta' => 'Corriente', 'moneda_id' => \App\Models\Moneda::idPorCodigo('NIO'),
            'cuenta_contable_id' => CuentaContable::where('codigo', '1.1.2.1')->value('id'), 'saldo_actual' => 1000, 'activa' => true,
        ]);
        $this->retiro(['metodo_pago' => 'banco', 'monto' => 100, 'cuenta_bancaria_id' => $lafise->id])->assertSessionHas('success');

        $this->assertSame('banco', $this->filasDe('retiro.registrar')->sole()->despues['metodo_pago']);
    }

    public function test_un_retiro_en_usd_guarda_la_moneda_pedida_y_lo_asentado(): void
    {
        // Fase 3 (datos de entrada): los dólares salen de la caja (US$ 50 al costo 36.50) y se convierten a la tasa oficial.
        app(\App\Services\DivisaService::class)->ingresarDivisas('USD', \App\Services\FondosService::SESION, $this->caja->id, 50, 36.50);
        DB::table('tipos_cambio')->insert(['fecha' => '2026-11-20', 'moneda_origen_id' => \App\Models\Moneda::idPorCodigo('USD'),
            'moneda_destino_id' => \App\Models\Moneda::idPorCodigo('NIO'), 'tasa_compra' => 36.5, 'tasa_venta' => 36.8, 'created_at' => now(), 'updated_at' => now()]);
        $this->retiro(['moneda' => 'usd', 'monto' => 20])->assertSessionHas('success');

        $fila = $this->filasDe('retiro.registrar')->sole();
        $this->assertSame('USD', $fila->despues['moneda'], 'Se guarda la moneda que se pidió.');
        $this->assertSame('20.00', $fila->despues['monto']);
        $this->assertSame('36.800000', $fila->despues['tasa'], 'La tasa oficial del día del retiro.');
        // Fase 3 (corrección, decisión 3): antes el asiento posteaba los dólares como córdobas ('20.00'); ahora va
        // contra patrimonio a la tasa oficial: US$ 20 x 36.80.
        $this->assertSame('736.00', $fila->despues['monto_asentado_nio'], 'Y lo que el asiento realmente posteó en NIO.');
    }

    public function test_un_retiro_invalido_no_deja_fila(): void
    {
        $this->retiro(['monto' => 0])->assertSessionHasErrors('monto');
        $this->retiro(['concepto' => ''])->assertSessionHasErrors('concepto');

        $this->assertSame(0, BitacoraAccion::where('accion', 'retiro.registrar')->count());
        $this->assertSame(0, DB::table('retiros_propietario')->count());
    }

    public function test_si_la_bitacora_falla_el_retiro_se_revierte_completo(): void
    {
        $this->fallarLaBitacora();

        $this->retiro()->assertSessionHasErrors('error');

        $this->assertSame(0, DB::table('retiros_propietario')->count());
        $this->assertSame(0, DB::table('asientos_contables')->where('modulo_origen', 'retiros')->count());
    }

    public function test_un_gasto_deja_una_fila_con_monto_cuenta_y_asiento(): void
    {
        $cuenta = $this->cuentaGasto();
        $this->gasto()->assertSessionHas('success');

        $asiento = DB::table('asientos_contables')->where('modulo_origen', 'gastos')->sole();
        $fila = $this->filasDe('gasto.registrar')->sole();
        $this->assertFilaDeOperacion($fila, 'asiento_contable', (int) $asiento->id, '320.50', 'NIO', null, $this->alvaro->id, [
            'descripcion' => 'Pago de servicio de agua', 'cuenta_id' => (int) $cuenta->id, 'metodo_pago' => 'efectivo', 'asiento' => $asiento->numero_asiento,
        ]);
        $this->assertSame('contable', $fila->ambito);
        $this->assertNull($fila->motivo);
    }

    public function test_un_gasto_por_banco_guarda_el_metodo(): void
    {
        // Fase 3 (dato de entrada): un gasto por banco indica la cuenta bancaria de origen, con fondos.
        $bac = \App\Models\CuentaBancaria::create([
            'banco_id' => \App\Models\Banco::firstOrCreate(['codigo' => 'BAC'], ['nombre' => 'BAC', 'activo' => true])->id,
            'numero_cuenta' => 'BAC-GST-BIT', 'tipo_cuenta' => 'Corriente', 'moneda_id' => \App\Models\Moneda::idPorCodigo('NIO'),
            'cuenta_contable_id' => CuentaContable::where('codigo', '1.1.2.2')->value('id'), 'saldo_actual' => 1000, 'activa' => true,
        ]);
        $this->gasto(['metodo_pago' => 'bac', 'cuenta_bancaria_id' => $bac->id])->assertSessionHas('success');

        $this->assertSame('bac', $this->filasDe('gasto.registrar')->sole()->despues['metodo_pago']);
    }

    public function test_un_gasto_invalido_no_deja_fila(): void
    {
        $this->gasto(['monto' => 0])->assertSessionHasErrors('monto');
        $this->gasto(['metodo_pago' => 'cheque'])->assertSessionHasErrors('metodo_pago');

        $this->assertSame(0, BitacoraAccion::where('accion', 'gasto.registrar')->count());
    }

    public function test_si_la_bitacora_falla_el_gasto_se_revierte_completo(): void
    {
        $this->fallarLaBitacora();

        $this->gasto()->assertSessionHasErrors('error');

        $this->assertSame(0, DB::table('asientos_contables')->where('modulo_origen', 'gastos')->count());
    }
}
