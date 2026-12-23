<?php

namespace Tests\Feature\Caja;

use App\Models\BitacoraAccion;
use App\Models\CajaChica;
use App\Models\CuentaContable;
use App\Models\MovimientoCaja;
use App\Models\MovimientoCajaChica;
use App\Models\SesionCaja;
use App\Models\TipoGasto;
use App\Services\EfectivoTurnoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 3, commit 10 (caja chica, solo lo mínimo): el gasto de caja chica sale del efectivo de una caja abierta (la de
 * quien registra si no se indica otra), queda como salida `caja_chica` en movimientos_caja y el arqueo lo descuenta. Sin
 * caja abierta o sin efectivo en ella se rechaza sin efectos. Antes el gasto acreditaba 1.1.1 sin tocar ninguna caja:
 * el arqueo de la caja de donde salió el dinero mostraba un faltante.
 */
class CajaChicaDesdeCajaTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    private const PIN = '4826';

    private CajaChica $fondo;

    private TipoGasto $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // Álvaro con caja abierta: C$ 5,000
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN)]);
        RateLimiter::clear('pin-supervisor:'.$this->alvaro->id);
        $this->fondo = CajaChica::create(['codigo' => 'CCH-F3-'.uniqid(), 'responsable_id' => $this->alvaro->id, 'monto_fondo' => 2000, 'estado' => 'activa']);
        $this->tipo = TipoGasto::create(['codigo' => 'TG-F3-'.uniqid(), 'nombre' => 'Cafetería', 'cuenta_contable_id' => CuentaContable::where('codigo', '6.9')->value('id')]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function gasto(float $monto, array $extra = [])
    {
        return $this->post('/caja-chica/gasto', ['caja_chica_id' => $this->fondo->id, 'tipo_gasto_id' => $this->tipo->id,
            'descripcion' => 'Café y azúcar', 'monto' => $monto, 'pin_supervisor' => self::PIN] + $extra);
    }

    public function test_el_gasto_sale_de_la_caja_de_quien_registra_y_baja_el_esperado(): void
    {
        $turno = app(EfectivoTurnoService::class);
        $this->assertEquals(5000, $turno->esperadoNio($this->caja));

        $this->gasto(120)->assertSessionHasNoErrors()->assertSessionHas('success');

        $gasto = MovimientoCajaChica::where('caja_chica_id', $this->fondo->id)->sole();
        $salida = MovimientoCaja::where('documento_tipo', 'movimiento_caja_chica')->where('documento_id', $gasto->id)->sole();
        $this->assertSame($this->caja->id, (int) $salida->sesion_caja_id);
        $this->assertSame(['salida', 'NIO', 'caja_chica'], [$salida->sentido, $salida->moneda, $salida->tipo]);
        $this->assertEquals(120, $salida->monto);
        $this->assertEquals(4880, $turno->esperadoNio($this->caja->fresh()), 'El arqueo descuenta el gasto de la caja de donde salió.');

        $lineas = DB::table('detalle_asientos')->join('cuentas_contables', 'cuentas_contables.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $salida->asiento_contable_id)->orderBy('detalle_asientos.id')->get()
            ->map(fn ($l) => [$l->codigo, (float) $l->debe, (float) $l->haber])->all();
        $this->assertSame([['6.9', 120.0, 0.0], ['1.1.1', 0.0, 120.0]], $lineas, 'El asiento CCH no cambia.');

        $fila = BitacoraAccion::where('accion', 'caja_chica.gasto')->where('documento_id', $gasto->id)->sole();
        $this->assertEquals(['tipo' => 'caja', 'id' => $this->caja->id, 'moneda' => 'NIO'], $fila->despues['origen']);
    }

    public function test_sin_caja_abierta_se_rechaza_sin_efectos(): void
    {
        $this->caja->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);

        $this->gasto(120)->assertSessionHasErrors(['error' => 'Indique la caja abierta de la que sale el efectivo: quien registra no tiene una caja abierta. No se registró nada.']);

        $this->assertSame(0, MovimientoCajaChica::where('caja_chica_id', $this->fondo->id)->count());
        $this->assertSame(0, MovimientoCaja::where('documento_tipo', 'movimiento_caja_chica')->count());
    }

    public function test_una_caja_sin_efectivo_suficiente_rechaza_el_gasto(): void
    {
        $otra = SesionCaja::create(['user_id' => $this->crearUsuario('recep-cch@t.com', 'recepcion', 'Recepción / Caja')->id,
            'monto_apertura' => 100, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->gasto(150, ['sesion_caja_id' => $otra->id])
            ->assertSessionHasErrors(['error' => 'Fondos insuficientes en la caja #'.$otra->id.': disponible C$ 100.00, se necesitan C$ 150.00. No se registró nada.']);

        $this->assertSame(0, MovimientoCajaChica::where('caja_chica_id', $this->fondo->id)->count());
        $this->assertEquals(100, app(EfectivoTurnoService::class)->esperadoNio($otra));
    }

    public function test_la_caja_indicada_puede_ser_otra_caja_abierta(): void
    {
        $otra = SesionCaja::create(['user_id' => $this->crearUsuario('recep-cch2@t.com', 'recepcion', 'Recepción / Caja')->id,
            'monto_apertura' => 300, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->gasto(80, ['sesion_caja_id' => $otra->id])->assertSessionHasNoErrors();

        $this->assertEquals(220, app(EfectivoTurnoService::class)->esperadoNio($otra));
        $this->assertEquals(5000, app(EfectivoTurnoService::class)->esperadoNio($this->caja), 'La caja propia no se toca.');
    }
}
