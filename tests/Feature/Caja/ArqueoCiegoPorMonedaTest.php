<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\BitacoraAccion;
use App\Models\Moneda;
use App\Models\SaldoMoneda;
use App\Models\SesionCaja;
use App\Models\Usuario;
use App\Services\DivisaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * CAJ-01, 07, 09 y 15 y decisión 6. El cierre se cuenta a ciegas y es obligatorio para todos (también Álvaro),
 * córdobas y dólares por separado; la diferencia siempre se guarda y, si no es cero, exige motivo. El primer conteo
 * queda congelado: cambiarlo es un reconteo con PIN de un autorizador distinto de quien cierra (salvo Álvaro) y motivo.
 * Al abrir, todos cuentan; si no coincide con el cierre que reciben, motivo, ARQ-AP-* y el responsable es quien entregó.
 */
class ArqueoCiegoPorMonedaTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    private const PIN_ALVARO = '4826';

    private const PIN_RECEPCION = '9137';

    private const PIN_ADMIN = '5521';

    private Usuario $recepcion;

    private SesionCaja $turno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN_ALVARO)]);
        // La caja de Álvaro del escenario no interviene: se cierra a mano para que no sea "el último cierre".
        $this->caja->delete();

        $this->recepcion = $this->crearUsuario('recep-arq@t.com', 'recepcion', 'Recepción / Caja', ['pin_seguridad' => Hash::make(self::PIN_RECEPCION)]);
        $this->turno = SesionCaja::create(['user_id' => $this->recepcion->id, 'monto_apertura' => 500, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        DB::table('tipos_cambio')->insert([
            'fecha' => now()->toDateString(), 'moneda_origen_id' => Moneda::idPorCodigo('USD'), 'moneda_destino_id' => Moneda::idPorCodigo('NIO'),
            'tasa_compra' => 36.5, 'tasa_venta' => 36.8, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->recepcion);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function cerrar(array $datos)
    {
        return $this->post('/caja/cerrar', $datos + ['pin_supervisor' => self::PIN_RECEPCION]);
    }

    private function conUsd(SesionCaja $sesion, float $usd, float $costo): void
    {
        DB::transaction(fn () => (new DivisaService)->ingresarDivisas('USD', 'App\Models\SesionCaja', $sesion->id, $usd, $costo));
    }

    private function saldoUsd(SesionCaja $sesion): ?SaldoMoneda
    {
        return SaldoMoneda::where('moneda_id', Moneda::idPorCodigo('USD'))->where('ubicacion_id', $sesion->id)->first();
    }

    /** @return array<int, array{string, float, float}> */
    private function lineas(string $numero): array
    {
        return DB::table('detalle_asientos')->join('cuentas_contables', 'cuentas_contables.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', AsientoContable::where('numero_asiento', $numero)->value('id'))
            ->orderBy('detalle_asientos.id')->get()
            ->map(fn ($l) => [$l->codigo, (float) $l->debe, (float) $l->haber])->all();
    }

    // ------------------------------------------------------------------ cierre

    public function test_el_conteo_es_obligatorio_para_todos_los_roles_incluido_alvaro(): void
    {
        $this->cerrar([])->assertSessionHasErrors(['monto_fisico', 'monto_fisico_usd']);
        $this->cerrar(['monto_fisico' => 500])->assertSessionHasErrors('monto_fisico_usd');
        $this->assertSame('abierta', $this->turno->fresh()->estado);

        $this->turno->delete();
        $caja = SesionCaja::create(['user_id' => $this->alvaro->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $this->actingAs($this->alvaro)->post('/caja/cerrar', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHasErrors(['monto_fisico', 'monto_fisico_usd']);
        $this->assertSame('abierta', $caja->fresh()->estado);
    }

    public function test_la_pantalla_no_muestra_el_esperado_antes_de_contar(): void
    {
        $this->get('/caja/arqueo')->assertOk()
            ->assertDontSee('TOTAL TEÓRICO')
            ->assertDontSee('name="monto_fisico" step="0.01" min="0" value="500', false)
            ->assertSee('name="monto_fisico_usd"', false);
    }

    public function test_recepcion_cierra_con_faltante_y_motivo_y_queda_el_arq(): void
    {
        $this->cerrar(['monto_fisico' => 480, 'monto_fisico_usd' => 0, 'motivo' => 'Vuelto mal entregado'])->assertSessionHasNoErrors();

        $turno = $this->turno->fresh();
        $this->assertSame('cerrada', $turno->estado);
        $this->assertEquals(500, $turno->monto_teorico);
        $this->assertEquals(480, $turno->monto_fisico);
        $this->assertEquals(-20, $turno->diferencia);
        $this->assertEquals(0, $turno->diferencia_usd);
        $this->assertSame([['7.4', 20.0, 0.0], ['1.1.1', 0.0, 20.0]], $this->lineas('ARQ-'.str_pad($turno->id, 5, '0', STR_PAD_LEFT)));
    }

    public function test_el_faltante_en_dolares_sale_al_costo_promedio_contra_la_caja_en_dolares(): void
    {
        $this->conUsd($this->turno, 100, 36);

        $this->cerrar(['monto_fisico' => 500, 'monto_fisico_usd' => 90, 'motivo' => 'Faltan diez dólares'])->assertSessionHasNoErrors();

        $turno = $this->turno->fresh();
        $this->assertEquals(100, $turno->monto_teorico_usd);
        $this->assertEquals(90, $turno->monto_fisico_usd);
        $this->assertEquals(-10, $turno->diferencia_usd);
        $this->assertEquals(0, $turno->diferencia);
        $this->assertEquals(36, $turno->costo_promedio_usd_cierre);
        $this->assertEquals(90, $this->saldoUsd($turno)->saldo_actual, 'Los dólares de la caja quedan en lo contado.');
        $this->assertSame([['7.4', 360.0, 0.0], ['1.1.1.2', 0.0, 360.0]], $this->lineas('ARQ-'.str_pad($turno->id, 5, '0', STR_PAD_LEFT)));
    }

    public function test_un_sobrante_en_dolares_sin_costo_se_valora_a_la_tasa_oficial(): void
    {
        $this->cerrar(['monto_fisico' => 500, 'monto_fisico_usd' => 5, 'motivo' => 'Billete encontrado'])->assertSessionHasNoErrors();

        $this->assertEquals(5, $this->saldoUsd($this->turno)->saldo_actual);
        $this->assertSame([['1.1.1.2', 184.0, 0.0], ['7.3', 0.0, 184.0]], $this->lineas('ARQ-'.str_pad($this->turno->id, 5, '0', STR_PAD_LEFT)));
    }

    public function test_el_primer_conteo_queda_congelado_aunque_falte_el_motivo(): void
    {
        $this->cerrar(['monto_fisico' => 480, 'monto_fisico_usd' => 0])->assertSessionHasErrors('motivo');

        $turno = $this->turno->fresh();
        $this->assertSame('abierta', $turno->estado);
        $this->assertEquals(480, $turno->conteo_inicial);
        $this->assertEquals(0, $turno->conteo_inicial_usd);
        $this->assertNotNull($turno->conteo_inicial_at);

        // Otra cifra sin reconteo no pasa y no cambia nada.
        $this->cerrar(['monto_fisico' => 500, 'monto_fisico_usd' => 0])->assertSessionHasErrors('motivo_reconteo');
        $this->assertEquals(480, $this->turno->fresh()->conteo_inicial);
        $this->assertSame('abierta', $this->turno->fresh()->estado);

        // La misma cifra con motivo cierra con la diferencia.
        $this->cerrar(['monto_fisico' => 480, 'monto_fisico_usd' => 0, 'motivo' => 'Faltante confirmado'])->assertSessionHasNoErrors();
        $this->assertEquals(-20, $this->turno->fresh()->diferencia);
    }

    public function test_el_reconteo_exige_el_pin_de_otra_persona_y_guarda_ambas_cifras(): void
    {
        $this->cerrar(['monto_fisico' => 50, 'monto_fisico_usd' => 0])->assertSessionHasErrors('motivo');

        // El PIN propio no autoriza el reconteo (queda pin_fallido) y nada cambia.
        $this->cerrar(['monto_fisico' => 500, 'monto_fisico_usd' => 0, 'pin_reconteo' => self::PIN_RECEPCION, 'motivo_reconteo' => 'Tecleé 50 en vez de 500'])
            ->assertSessionHasErrors('pin_reconteo');
        $this->assertSame(1, BitacoraAccion::where('accion', 'caja.reconteo')->where('resultado', 'pin_fallido')->count());
        $this->assertSame('abierta', $this->turno->fresh()->estado);

        // Sin motivo de reconteo tampoco.
        $this->cerrar(['monto_fisico' => 500, 'monto_fisico_usd' => 0, 'pin_reconteo' => self::PIN_ALVARO])->assertSessionHasErrors('motivo_reconteo');

        $this->cerrar(['monto_fisico' => 500, 'monto_fisico_usd' => 0, 'pin_reconteo' => self::PIN_ALVARO, 'motivo_reconteo' => 'Tecleé 50 en vez de 500'])
            ->assertSessionHasNoErrors();

        $turno = $this->turno->fresh();
        $this->assertSame('cerrada', $turno->estado);
        $this->assertEquals(50, $turno->conteo_inicial);
        $this->assertEquals(500, $turno->monto_fisico);
        $this->assertEquals(0, $turno->diferencia);
        $this->assertSame($this->alvaro->id, (int) $turno->reconteo_autorizado_por);
        $fila = BitacoraAccion::where('accion', 'caja.reconteo')->where('resultado', 'ejecutada')->sole();
        $this->assertSame($this->recepcion->id, $fila->usuario_id);
        $this->assertSame($this->alvaro->id, $fila->autorizado_por);
        $this->assertSame('Tecleé 50 en vez de 500', $fila->motivo);
        $this->assertEquals(50, $fila->antes['conteo']);
        $this->assertEquals(500, $fila->despues['conteo']);
        $this->assertNull(AsientoContable::where('numero_asiento', 'ARQ-'.str_pad($turno->id, 5, '0', STR_PAD_LEFT))->first(), 'Sin diferencia final no hay ARQ.');
    }

    public function test_un_delegado_no_autoriza_el_reconteo_de_su_propio_cierre_pero_alvaro_si(): void
    {
        $admin = $this->crearUsuario('admin-arq@t.com', 'admin', 'Administrador', ['pin_seguridad' => Hash::make(self::PIN_ADMIN)]);
        DB::table('accion_autorizadores')->insert(['accion' => 'caja.reconteo', 'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->turno->delete();
        $caja = SesionCaja::create(['user_id' => $admin->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $this->actingAs($admin);
        $base = ['pin_supervisor' => self::PIN_ADMIN, 'monto_fisico_usd' => 0];

        $this->post('/caja/cerrar', $base + ['monto_fisico' => 10])->assertSessionHasErrors('motivo');
        $this->post('/caja/cerrar', $base + ['monto_fisico' => 0, 'pin_reconteo' => self::PIN_ADMIN, 'motivo_reconteo' => 'Error de tecleo'])
            ->assertSessionHasErrors('pin_reconteo');
        $this->assertSame('abierta', $caja->fresh()->estado);

        // Álvaro sí puede autorizar el reconteo de su propio cierre.
        $caja->delete();
        $suya = SesionCaja::create(['user_id' => $this->alvaro->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $this->actingAs($this->alvaro);
        $this->post('/caja/cerrar', ['pin_supervisor' => self::PIN_ALVARO, 'monto_fisico_usd' => 0, 'monto_fisico' => 10])->assertSessionHasErrors('motivo');
        $this->post('/caja/cerrar', ['pin_supervisor' => self::PIN_ALVARO, 'monto_fisico_usd' => 0, 'monto_fisico' => 0, 'pin_reconteo' => self::PIN_ALVARO, 'motivo_reconteo' => 'Error de tecleo'])
            ->assertSessionHasNoErrors();
        $this->assertSame('cerrada', $suya->fresh()->estado);
    }

    // ----------------------------------------------------------------- apertura

    /** Cierra el turno de recepción con C$ 500 y US$ 90 al costo 36, y abre sesión como otro cajero. */
    private function cierreConDolares(): Usuario
    {
        $this->conUsd($this->turno, 90, 36);
        $this->cerrar(['monto_fisico' => 500, 'monto_fisico_usd' => 90])->assertSessionHasNoErrors();
        $otro = $this->crearUsuario('recep2-arq@t.com', 'recepcion', 'Recepción / Caja');
        $this->actingAs($otro);

        return $otro;
    }

    public function test_la_apertura_exige_contar_en_ambas_monedas(): void
    {
        $this->cierreConDolares();

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHasErrors(['monto_apertura', 'monto_apertura_usd']);
    }

    public function test_abrir_con_el_conteo_exacto_recibe_el_cierre_y_sus_dolares_al_mismo_costo(): void
    {
        $otro = $this->cierreConDolares();

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 500, 'monto_apertura_usd' => 90])->assertSessionHasNoErrors();

        $nueva = SesionCaja::where('user_id', $otro->id)->where('estado', 'abierta')->sole();
        $this->assertSame($this->turno->id, (int) $nueva->hereda_de_sesion_id);
        $this->assertEquals(500, $nueva->monto_apertura);
        $this->assertEquals(90, $nueva->monto_apertura_usd);
        $this->assertEquals(0, $nueva->diferencia_apertura);
        $this->assertEquals(0, $this->saldoUsd($this->turno)->saldo_actual, 'Los dólares salen del turno cerrado...');
        $this->assertEquals(90, $this->saldoUsd($nueva)->saldo_actual, '...y entran al nuevo...');
        $this->assertEquals(36, $this->saldoUsd($nueva)->costo_promedio_ponderado, '...a su mismo costo.');
        $this->assertNull(AsientoContable::where('numero_asiento', 'like', 'ARQ-AP-%')->first());
    }

    public function test_abrir_con_diferencia_exige_motivo_genera_arq_ap_y_el_responsable_es_quien_entrego(): void
    {
        $otro = $this->cierreConDolares();

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 450, 'monto_apertura_usd' => 90])
            ->assertSessionHasErrors('motivo');
        $this->assertSame(0, SesionCaja::where('user_id', $otro->id)->count());

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 450, 'monto_apertura_usd' => 80, 'motivo' => 'Faltan 50 córdobas y 10 dólares'])
            ->assertSessionHasNoErrors();

        $nueva = SesionCaja::where('user_id', $otro->id)->sole();
        $this->assertEquals(-50, $nueva->diferencia_apertura);
        $this->assertEquals(-10, $nueva->diferencia_apertura_usd);
        $numero = 'ARQ-AP-'.str_pad($nueva->id, 5, '0', STR_PAD_LEFT);
        $this->assertSame([['7.4', 50.0, 0.0], ['1.1.1', 0.0, 50.0], ['7.4', 360.0, 0.0], ['1.1.1.2', 0.0, 360.0]], $this->lineas($numero));
        $this->assertSame($this->recepcion->id, (int) AsientoContable::where('numero_asiento', $numero)->value('usuario_id'));

        $fila = BitacoraAccion::where('accion', 'caja.abrir')->where('documento_id', $nueva->id)->sole();
        $this->assertSame($otro->id, $fila->usuario_id);
        $this->assertSame($this->recepcion->id, $fila->despues['responsable_diferencia_id']);
        $this->assertSame($numero, $fila->despues['asiento']);
        $this->assertSame('Faltan 50 córdobas y 10 dólares', $fila->motivo);
        $this->assertEquals(80, $this->saldoUsd($nueva)->saldo_actual);
    }

    public function test_un_mismo_cierre_solo_se_hereda_una_vez(): void
    {
        $otro = $this->cierreConDolares();
        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 500, 'monto_apertura_usd' => 90])->assertSessionHasNoErrors();

        $tercero = $this->crearUsuario('recep3-arq@t.com', 'recepcion', 'Recepción / Caja');
        $this->actingAs($tercero);
        // Contar lo mismo que el cierre ya recibido es una diferencia: ese cierre ya no se entrega.
        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 500, 'monto_apertura_usd' => 0])->assertSessionHasErrors('motivo');
        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 0, 'monto_apertura_usd' => 0])->assertSessionHasNoErrors();

        $this->assertNull(SesionCaja::where('user_id', $tercero->id)->sole()->hereda_de_sesion_id);
        $this->assertSame(1, SesionCaja::where('hereda_de_sesion_id', $this->turno->id)->count());
        $this->assertNotNull($otro);
    }
}
