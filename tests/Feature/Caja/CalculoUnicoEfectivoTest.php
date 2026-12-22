<?php

namespace Tests\Feature\Caja;

use App\Models\BitacoraAccion;
use App\Models\MovimientoCaja;
use App\Services\EfectivoTurnoService;
use App\Services\FondosService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Support\BankBalanceFixtures;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * CAJ-02: el efectivo esperado de un turno es UN solo cálculo (EfectivoTurnoService), el mismo para el cierre y para
 * validar las salidas de fondos. Antes el cierre solo sumaba apertura + ventas (ignoraba depósitos, transferencias y la
 * mesa de cambio) y FondosService restaba las salidas pero no sumaba entradas (banco→caja, venta de USD).
 */
class CalculoUnicoEfectivoTest extends TestCase
{
    use BankBalanceFixtures, DatabaseTransactions, EscenarioOperaciones;

    private const PIN_ALVARO = '4826';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // Álvaro con caja abierta: apertura C$ 5,000
        $this->prepararInventarioParaVender();
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN_ALVARO)]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    /** Turno con todas las entradas y salidas de efectivo que hoy se registran. Esperado: C$ 5,670 y USD 5. */
    private function turnoConMovimientos(): void
    {
        // + 1,000: venta pagada con 1,200 y vuelto de 200
        $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1200, 'tasa' => 1]],
        ]);

        $banco = $this->bankFixture(1000);
        // − 300: depósito de la caja al banco
        $this->post('/bancos/depositar', ['cuenta_destino_id' => $banco->id, 'monto' => 300, 'caja_origen_id' => $this->caja->id, 'moneda' => 'nio'])
            ->assertSessionHasNoErrors();
        // + 200: retiro de fondos del banco a la caja
        $this->post('/bancos/transferir', [
            'origen_tipo' => 'banco', 'origen_id' => $banco->id, 'destino_tipo' => 'sesion', 'destino_id' => $this->caja->id,
            'monto' => 200, 'concepto' => 'Fondo para cambio',
        ])->assertSessionHasNoErrors();

        $mesa = ['origen_tipo' => 'sesion', 'origen_id' => $this->caja->id, 'destino_tipo' => 'sesion', 'destino_id' => $this->caja->id];
        // − 365: compra de USD 10 a 36.50
        $this->post('/mesa-cambio/operar', $mesa + ['tipo' => 'compra', 'monto_usd' => 10, 'tasa_aplicada' => 36.5, 'tasa_oficial' => 36.5])
            ->assertSessionHasNoErrors();
        // + 185: venta de USD 5 a 37.00
        $this->post('/mesa-cambio/operar', $mesa + ['tipo' => 'venta', 'monto_usd' => 5, 'tasa_aplicada' => 37, 'tasa_oficial' => 36.5])
            ->assertSessionHasNoErrors();

        // − 50: una salida del libro de movimientos de caja (gastos, retiros, etc. se ligan en los commits siguientes)
        MovimientoCaja::create([
            'sesion_caja_id' => $this->caja->id, 'moneda' => 'NIO', 'sentido' => 'salida', 'monto' => 50, 'tipo' => 'gasto',
            'user_id' => $this->alvaro->id, 'fecha' => now(),
        ]);
    }

    public function test_el_calculo_suma_entradas_y_resta_salidas_de_todo_el_turno(): void
    {
        $this->turnoConMovimientos();

        $posicion = app(EfectivoTurnoService::class)->posicion($this->caja->fresh());

        $this->assertEquals(5670, $posicion['nio']);
        $this->assertEquals(5, $posicion['usd']);
        $this->assertEquals([
            'apertura' => 5000, 'cobros_efectivo' => 1000, 'transferencias_recibidas' => 200, 'transferencias_enviadas' => -300,
            'cambio_ventas_usd' => 185, 'cambio_compras_usd' => -365, 'otros_movimientos' => -50,
        ], $posicion['desglose']);
    }

    public function test_la_validacion_de_fondos_y_el_cierre_usan_la_misma_cifra(): void
    {
        $this->turnoConMovimientos();

        $this->assertEquals(5670, app(FondosService::class)->efectivoNioDisponible($this->caja->fresh()));

        $this->post('/caja/cerrar', ['pin_supervisor' => self::PIN_ALVARO, 'monto_fisico' => 5670, 'monto_fisico_usd' => 5])->assertSessionHasNoErrors();
        $fila = BitacoraAccion::where('accion', 'caja.cerrar')->where('documento_id', $this->caja->id)->sole();
        $this->assertEquals(5670, $fila->despues['monto_teorico']);
    }
}
