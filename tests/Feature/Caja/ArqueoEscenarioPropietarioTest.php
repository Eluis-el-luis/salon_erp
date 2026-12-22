<?php

namespace Tests\Feature\Caja;

use App\Models\BitacoraAccion;
use App\Models\Pago;
use App\Models\SesionCaja;
use App\Models\Venta;
use App\Services\EfectivoTurnoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 1 del 2026-12-22. El propietario abrió con C$ 1,000, vendió C$ 500 en efectivo, compró USD 10 a 37 y contó
 * C$ 1,080: esperaba -50 y el cierre dio -550. En salon_erp (sesión #10) hay DOS ventas idénticas de C$ 500 (#6 y #7)
 * creadas con un segundo de diferencia: doble envío del POS. El cálculo del esperado era correcto; el defecto es que
 * POST /sales no era idempotente. Ahora el POS manda una clave de envío por cobro y el servidor devuelve la misma
 * venta si la clave se repite (una sola venta, un solo pago, un solo asiento).
 */
class ArqueoEscenarioPropietarioTest extends TestCase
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

    private function venta500(array $pagos, ?string $clave = null, ?string $vuelto = null): array
    {
        return [
            'cart' => [['id' => $this->shampoo->id, 'precio_c' => 500, 'quantity' => 1, 'type' => 'producto_venta']],
            'discount' => 0, 'action' => 'pagar', 'payments' => $pagos,
        ] + ($clave ? ['clave_envio' => $clave] : []) + ($vuelto ? ['change_currency' => $vuelto] : []);
    }

    private function efectivoNio(float $monto): array
    {
        return [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => $monto, 'tasa' => 1]];
    }

    private function cerrar(float $nio, float $usd, ?string $motivo = null)
    {
        return $this->post('/caja/cerrar', ['monto_fisico' => $nio, 'monto_fisico_usd' => $usd, 'pin_supervisor' => self::PIN_ALVARO]
            + ($motivo ? ['motivo' => $motivo] : []));
    }

    private function esperado(): array
    {
        return app(EfectivoTurnoService::class)->posicion($this->caja->fresh());
    }

    public function test_escenario_del_propietario_con_doble_envio_da_diferencia_de_menos_50(): void
    {
        $ventasAntes = Venta::count();
        $clave = (string) Str::uuid();

        $primera = $this->postJson('/sales', $this->venta500($this->efectivoNio(500), $clave))->assertStatus(201);
        $segunda = $this->postJson('/sales', $this->venta500($this->efectivoNio(500), $clave))->assertStatus(200);

        $this->assertSame($primera->json('sale_id'), $segunda->json('sale_id'), 'El reenvío devuelve la misma venta.');
        $this->assertTrue((bool) $segunda->json('repetida'));
        $this->assertSame($ventasAntes + 1, Venta::count(), 'Un doble envío crea una sola venta.');
        $this->assertSame(1, Pago::where('venta_id', $primera->json('sale_id'))->count());
        $this->assertSame(1, BitacoraAccion::where('accion', 'venta.crear')->where('documento_id', $primera->json('sale_id'))->count());

        $this->post('/mesa-cambio/operar', [
            'tipo' => 'compra', 'monto_usd' => 10, 'tasa_aplicada' => 37, 'tasa_oficial' => 37,
            'origen_tipo' => 'sesion', 'origen_id' => $this->caja->id, 'destino_tipo' => 'sesion', 'destino_id' => $this->caja->id,
        ])->assertSessionHasNoErrors();

        $posicion = $this->esperado();
        $this->assertEquals(1130, $posicion['nio'], '1,000 + 500 − 370.');
        $this->assertEquals(10, $posicion['usd']);

        $this->cerrar(1080, 10, 'Faltan cincuenta córdobas')->assertSessionHasNoErrors();
        $caja = $this->caja->fresh();
        $this->assertSame('cerrada', $caja->estado);
        $this->assertEquals(-50, $caja->diferencia);
        $this->assertEquals(0, $caja->diferencia_usd);
    }

    public function test_dos_ventas_con_claves_distintas_son_dos_ventas(): void
    {
        $this->postJson('/sales', $this->venta500($this->efectivoNio(500), (string) Str::uuid()))->assertStatus(201);
        $this->postJson('/sales', $this->venta500($this->efectivoNio(500), (string) Str::uuid()))->assertStatus(201);

        $this->assertEquals(2000, $this->esperado()['nio']);
    }

    public function test_la_clave_de_otro_cajero_no_devuelve_su_venta(): void
    {
        $clave = (string) Str::uuid();
        $this->postJson('/sales', $this->venta500($this->efectivoNio(500), $clave))->assertStatus(201);

        $otro = $this->crearUsuario('alvaro-2@t.com', 'alvaro', 'Álvaro (Propietario)');
        SesionCaja::create(['user_id' => $otro->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $this->actingAs($otro)->postJson('/sales', $this->venta500($this->efectivoNio(500), $clave))->assertStatus(409);
    }

    public function test_la_base_impide_dos_ventas_con_la_misma_clave(): void
    {
        $clave = (string) Str::uuid();
        $fila = ['cashier_id' => $this->alvaro->id, 'subtotal' => 1, 'total' => 1, 'clave_envio' => $clave, 'created_at' => now(), 'updated_at' => now()];
        DB::table('sales')->insert($fila);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => DB::table('sales')->insert($fila));
    }

    public function test_pago_exacto(): void
    {
        $this->postJson('/sales', $this->venta500($this->efectivoNio(500), (string) Str::uuid()))->assertStatus(201);

        $this->assertEquals(1500, $this->esperado()['nio']);
        $this->cerrar(1500, 0)->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->caja->fresh()->diferencia);
    }

    public function test_vuelto_en_cordobas(): void
    {
        $this->postJson('/sales', $this->venta500($this->efectivoNio(700), (string) Str::uuid()))->assertStatus(201);

        $this->assertEquals(1500, $this->esperado()['nio'], 'Recibe 700 y entrega 200 de vuelto.');
        $this->cerrar(1500, 0)->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->caja->fresh()->diferencia);
    }

    public function test_pago_en_dolares_con_vuelto_en_cordobas(): void
    {
        $this->postJson('/sales', $this->venta500([['metodo' => 'efectivo', 'moneda' => 'usd', 'monto' => 20, 'tasa' => 37]], (string) Str::uuid(), 'nio'))
            ->assertStatus(201);

        $posicion = $this->esperado();
        $this->assertEquals(760, $posicion['nio'], 'Recibe USD 20 (C$ 740) y entrega C$ 240 de vuelto: 1,000 − 240.');
        $this->assertEquals(20, $posicion['usd']);
        $this->cerrar(760, 20)->assertSessionHasNoErrors();
        $caja = $this->caja->fresh();
        $this->assertEquals(0, $caja->diferencia);
        $this->assertEquals(0, $caja->diferencia_usd);
    }

    public function test_venta_retenida_y_aprobada_entra_una_sola_vez(): void
    {
        $recepcion = $this->crearUsuario('recep-esc@t.com', 'recepcion', 'Recepción / Caja');
        $turno = SesionCaja::create(['user_id' => $recepcion->id, 'monto_apertura' => 1000, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $clave = (string) Str::uuid();

        $this->actingAs($recepcion)->postJson('/sales', $this->venta500($this->efectivoNio(500), $clave))->assertStatus(201);
        $this->actingAs($recepcion)->postJson('/sales', $this->venta500($this->efectivoNio(500), $clave))->assertStatus(200)
            ->assertJson(['pendiente_aprobacion' => true, 'repetida' => true]);
        $venta = Venta::where('clave_envio', $clave)->sole();
        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->status);
        $this->assertEquals(1000, app(EfectivoTurnoService::class)->esperadoNio($turno->fresh()), 'Retenida: aún no entra al esperado.');

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/aprobar", ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHas('success');
        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/aprobar", ['pin_supervisor' => self::PIN_ALVARO]);

        $this->assertSame(1, Pago::where('venta_id', $venta->id)->count(), 'Aprobar dos veces no duplica el pago.');
        $this->assertEquals(1500, app(EfectivoTurnoService::class)->esperadoNio($turno->fresh()));
    }
}
