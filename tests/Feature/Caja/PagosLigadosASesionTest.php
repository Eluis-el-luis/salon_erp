<?php

namespace Tests\Feature\Caja;

use App\Models\Cliente;
use App\Models\Pago;
use App\Models\SesionCaja;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Cada línea del libro de pagos queda ligada a la sesión de caja donde entró o salió el efectivo (pagos.sesion_caja_id).
 * Antes el arqueo la deducía por cajero y fecha de la venta, y un cobro en efectivo sin caja abierta se aceptaba.
 */
class PagosLigadosASesionTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    private const PIN_ALVARO = '4826';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        $this->prepararInventarioParaVender();
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN_ALVARO)]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    public function test_el_cobro_en_efectivo_y_su_vuelto_quedan_ligados_a_la_caja_del_cajero(): void
    {
        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1200, 'tasa' => 1]],
        ]);

        $pagos = Pago::where('venta_id', $id)->orderBy('id')->get();
        $this->assertSame(['pago', 'vuelto'], $pagos->pluck('tipo')->all());
        $this->assertSame([$this->caja->id, $this->caja->id], $pagos->pluck('sesion_caja_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_el_cobro_de_una_factura_a_credito_queda_en_la_caja_de_quien_cobra(): void
    {
        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'credito',
            'client_id' => Cliente::create(['name' => 'Cliente ligado'])->id,
        ]);

        $this->postJson("/ventas/{$id}/cobrar", [
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]],
        ])->assertOk();

        $this->assertSame($this->caja->id, (int) Pago::where('venta_id', $id)->sole()->sesion_caja_id);
    }

    /**
     * Venta retenida SIN caja ligada (creada antes de sales.sesion_caja_id): su efectivo no pasó por ningún arqueo, así
     * que aprobarla exige una caja abierta. (Una retenida ligada a una caja ya cerrada sí se aprueba sin caja abierta: su
     * efectivo se contó en ese arqueo; lo cubre VentasRetenidasArqueoTest.)
     */
    public function test_aprobar_una_venta_retenida_en_efectivo_sin_ninguna_caja_abierta_se_rechaza(): void
    {
        $recepcion = $this->crearUsuario('recep-lig@t.com', 'recepcion', 'Recepción / Caja');
        $sesion = SesionCaja::create(['user_id' => $recepcion->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $this->actingAs($recepcion);
        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]],
        ]);
        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, Venta::find($id)->status);
        Venta::whereKey($id)->update(['sesion_caja_id' => null]); // como una venta retenida anterior al cambio

        // Se cierran la caja de recepción y la de Álvaro: nadie tiene una caja abierta donde ligar el efectivo.
        $sesion->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);
        $this->caja->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$id}/aprobar", ['pin_supervisor' => self::PIN_ALVARO])
            ->assertSessionHas('error');

        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, Venta::find($id)->status);
        $this->assertSame(0, Pago::where('venta_id', $id)->count());
    }
}
