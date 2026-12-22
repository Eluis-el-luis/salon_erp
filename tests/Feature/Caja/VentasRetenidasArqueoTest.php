<?php

namespace Tests\Feature\Caja;

use App\Models\BitacoraAccion;
use App\Models\Moneda;
use App\Models\MovimientoCaja;
use App\Models\Pago;
use App\Models\SaldoMoneda;
use App\Models\SesionCaja;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\EfectivoTurnoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * CAJ-03 y decisión 4. El efectivo de una venta pendiente de aprobación está en el cajón pero no es del salón: el
 * arqueo lo separa en su propia línea (no es diferencia). Si se aprueba con la caja abierta, entra al esperado de esa
 * caja; si se aprueba después del cierre, sus pagos se ligan a la caja cerrada sin mover efectivo otra vez. Si se
 * rechaza con la caja abierta, no se mueve nada; si su caja ya cerró, el efectivo sale de la caja abierta que elige
 * quien rechaza (por defecto, la del cajero), con el rechazo habitual por fondos insuficientes; sin caja abierta, no se
 * rechaza.
 */
class VentasRetenidasArqueoTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    private const PIN_ALVARO = '4826';

    private const PIN_RECEPCION = '9137';

    private Usuario $recepcion;

    private SesionCaja $turno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // Álvaro con su caja abierta (C$ 5,000)
        $this->prepararInventarioParaVender();
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN_ALVARO)]);
        $this->recepcion = $this->crearUsuario('recep-ret@t.com', 'recepcion', 'Recepción / Caja', ['pin_seguridad' => Hash::make(self::PIN_RECEPCION)]);
        $this->turno = SesionCaja::create(['user_id' => $this->recepcion->id, 'monto_apertura' => 500, 'estado' => 'abierta', 'fecha_apertura' => now()]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    /** Recepción vende un servicio de C$ 1,000: la venta queda retenida. */
    private function ventaRetenida(array $pagos = [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1200, 'tasa' => 1]], ?string $vuelto = null): Venta
    {
        $this->actingAs($this->recepcion);
        $id = $this->vender(['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar', 'payments' => $pagos] + ($vuelto ? ['change_currency' => $vuelto] : []));
        $venta = Venta::findOrFail($id);
        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->status);

        return $venta;
    }

    private function cerrarTurno(float $nio, float $usd = 0)
    {
        return $this->actingAs($this->recepcion)->post('/caja/cerrar', ['monto_fisico' => $nio, 'monto_fisico_usd' => $usd, 'pin_supervisor' => self::PIN_RECEPCION]);
    }

    private function usdDe(SesionCaja $sesion): float
    {
        return (float) SaldoMoneda::where('moneda_id', Moneda::idPorCodigo('USD'))->where('ubicacion_id', $sesion->id)->value('saldo_actual');
    }

    public function test_la_venta_retenida_queda_ligada_a_la_caja_y_su_efectivo_va_en_una_linea_aparte(): void
    {
        $venta = $this->ventaRetenida();

        $this->assertSame($this->turno->id, (int) $venta->sesion_caja_id);
        $retenido = app(EfectivoTurnoService::class)->retenido($this->turno);
        $this->assertEquals(1000, $retenido['nio'], 'Cobró 1,200 y dio 200 de vuelto.');
        $this->assertSame([$venta->id], $retenido['ventas']);
        $this->assertEquals(500, app(EfectivoTurnoService::class)->esperadoNio($this->turno), 'El esperado no la incluye.');

        // En el cajón hay 500 + 1,000: contar 1,500 es un cierre exacto, con la línea de retenidas aparte.
        $this->cerrarTurno(1500)->assertSessionHasNoErrors();
        $turno = $this->turno->fresh();
        $this->assertSame('cerrada', $turno->estado);
        $this->assertEquals(0, $turno->diferencia);
        $this->assertEquals(500, $turno->monto_teorico);
        $this->assertEquals(1000, $turno->monto_retenido);
        $fila = BitacoraAccion::where('accion', 'caja.cerrar')->where('documento_id', $turno->id)->sole();
        $this->assertEquals(1000, $fila->despues['retenido']);
        $this->assertSame([$venta->id], $fila->despues['ventas_retenidas']);
    }

    public function test_aprobada_con_la_caja_abierta_entra_al_esperado_de_esa_caja(): void
    {
        $venta = $this->ventaRetenida();

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/aprobar", ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHas('success');

        $this->assertSame([$this->turno->id], Pago::where('venta_id', $venta->id)->pluck('sesion_caja_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertEquals(1500, app(EfectivoTurnoService::class)->esperadoNio($this->turno->fresh()));
        $this->assertEquals(0, app(EfectivoTurnoService::class)->retenido($this->turno)['nio']);
        $this->assertEquals(5000, app(EfectivoTurnoService::class)->esperadoNio($this->caja->fresh()), 'No entra a la caja de quien aprueba.');
    }

    public function test_aprobada_despues_del_cierre_liga_los_pagos_a_la_caja_cerrada_sin_mover_efectivo(): void
    {
        $venta = $this->ventaRetenida();
        $this->cerrarTurno(1500)->assertSessionHasNoErrors();

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/aprobar", ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_PAGADA, $venta->fresh()->status);
        $this->assertSame([$this->turno->id], Pago::where('venta_id', $venta->id)->pluck('sesion_caja_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertEquals(5000, app(EfectivoTurnoService::class)->esperadoNio($this->caja->fresh()), 'Ninguna caja abierta cambia.');
        $this->assertSame(0, MovimientoCaja::count());
    }

    public function test_rechazada_con_la_caja_abierta_no_mueve_nada(): void
    {
        $venta = $this->ventaRetenida();

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/rechazar", ['motivo' => 'Cliente no recibió el servicio', 'pin_supervisor' => self::PIN_ALVARO])
            ->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_ANULADA, $venta->fresh()->status);
        $this->assertSame(0, MovimientoCaja::count());
        $this->assertEquals(0, app(EfectivoTurnoService::class)->retenido($this->turno)['nio']);
    }

    public function test_rechazada_despues_del_cierre_sin_caja_abierta_avisa_y_no_rechaza(): void
    {
        $venta = $this->ventaRetenida();
        $this->cerrarTurno(1500)->assertSessionHasNoErrors();
        $this->caja->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/rechazar", ['motivo' => 'Cliente no recibió el servicio', 'pin_supervisor' => self::PIN_ALVARO])
            ->assertSessionHas('error');

        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->fresh()->status);
        $this->assertSame(0, MovimientoCaja::count());
    }

    public function test_rechazada_despues_del_cierre_devuelve_el_efectivo_de_la_caja_elegida(): void
    {
        $venta = $this->ventaRetenida();
        $this->cerrarTurno(1500)->assertSessionHasNoErrors();

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/rechazar", [
            'motivo' => 'Cliente no recibió el servicio', 'pin_supervisor' => self::PIN_ALVARO, 'caja_devolucion_id' => $this->caja->id,
        ])->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_ANULADA, $venta->fresh()->status);
        $movimiento = MovimientoCaja::sole();
        $this->assertSame($this->caja->id, (int) $movimiento->sesion_caja_id);
        $this->assertSame('salida', $movimiento->sentido);
        $this->assertEquals(1000, $movimiento->monto);
        $this->assertSame('devolucion_rechazo', $movimiento->tipo);
        $this->assertEquals(4000, app(EfectivoTurnoService::class)->esperadoNio($this->caja->fresh()));
        $fila = BitacoraAccion::where('accion', 'aprobacion.venta')->where('documento_id', $venta->id)->where('resultado', 'ejecutada')->sole();
        $this->assertSame($this->caja->id, $fila->despues['devolucion_efectivo']['caja_id']);
        $this->assertEquals(1000, $fila->despues['devolucion_efectivo']['nio']);
    }

    public function test_sin_elegir_caja_la_devolucion_sale_de_la_caja_abierta_del_cajero_original(): void
    {
        $venta = $this->ventaRetenida();
        $this->cerrarTurno(1500)->assertSessionHasNoErrors();
        $nueva = SesionCaja::create(['user_id' => $this->recepcion->id, 'monto_apertura' => 1500, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/rechazar", ['motivo' => 'Cliente no recibió el servicio', 'pin_supervisor' => self::PIN_ALVARO])
            ->assertSessionHas('success');

        $this->assertSame($nueva->id, (int) MovimientoCaja::sole()->sesion_caja_id);
        $this->assertEquals(500, app(EfectivoTurnoService::class)->esperadoNio($nueva->fresh()));
    }

    public function test_la_devolucion_con_efectivo_insuficiente_se_rechaza(): void
    {
        $venta = $this->ventaRetenida();
        $this->cerrarTurno(1500)->assertSessionHasNoErrors();
        $pobre = SesionCaja::create(['user_id' => $this->recepcion->id, 'monto_apertura' => 300, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/rechazar", [
            'motivo' => 'Cliente no recibió el servicio', 'pin_supervisor' => self::PIN_ALVARO, 'caja_devolucion_id' => $pobre->id,
        ])->assertSessionHas('error');

        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->fresh()->status);
        $this->assertSame(0, MovimientoCaja::count());
    }

    public function test_los_dolares_retenidos_se_cuentan_aparte_y_pasan_a_la_caja_al_cerrar(): void
    {
        // US$ 30 a 36.50 = C$ 1,095 por una venta de C$ 1,000: vuelto de C$ 95.
        $venta = $this->ventaRetenida([['metodo' => 'efectivo', 'moneda' => 'usd', 'monto' => 30, 'tasa' => 36.5]], 'nio');
        $retenido = app(EfectivoTurnoService::class)->retenido($this->turno);
        $this->assertEquals(-95, $retenido['nio']);
        $this->assertEquals(30, $retenido['usd']);

        // En el cajón: 500 − 95 córdobas y 30 dólares.
        $this->cerrarTurno(405, 30)->assertSessionHasNoErrors();
        $turno = $this->turno->fresh();
        $this->assertEquals(0, $turno->diferencia);
        $this->assertEquals(0, $turno->diferencia_usd);
        $this->assertEquals(30, $turno->monto_retenido_usd);
        $this->assertEquals(30, $this->usdDe($turno), 'Los dólares retenidos quedan en el saldo de la caja para el turno siguiente.');

        // Aprobada después: no se vuelven a ingresar.
        $this->actingAs($this->alvaro)->post("/aprobaciones/venta/{$venta->id}/aprobar", ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHas('success');
        $this->assertEquals(30, $this->usdDe($turno));
    }
}
