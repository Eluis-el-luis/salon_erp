<?php

namespace Tests\Feature\Permisos;

use App\Models\Articulo;
use App\Models\BitacoraAccion;
use App\Models\FormulaServicio;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fase D: servicios. El precio base y el de las variantes quedan en la bitacora al crearse y, al cambiar,
 * exigen motivo; la baja de un servicio (ServicioController::destroy) exige motivo; los cambios de formula
 * (consumo estandar, que mueve el costo de insumos) dejan rastro.
 */
class ServicioBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Usuario::create([
            'name' => 'D6 admin', 'email' => uniqid('d6s').'@d6.test', 'password' => 'clave-segura-1',
            'role' => 'admin', 'role_id' => Rol::firstOrCreate(['name' => 'D6 admin'])->id, 'is_active' => true,
        ]);
        // La baja de un servicio exige el PIN de un autorizador (EliminarServicioPinTest prueba el PIN en detalle).
        Usuario::create([
            'name' => 'D6 alvaro', 'email' => uniqid('d6a').'@d6.test', 'password' => 'clave-segura-1',
            'pin_seguridad' => Hash::make(self::PIN_ALVARO),
            'role' => 'alvaro', 'role_id' => Rol::firstOrCreate(['name' => 'D6 alvaro'])->id, 'is_active' => true,
        ]);
        $this->actingAs($this->admin);
    }

    private const PIN_ALVARO = '4826';

    private function servicio(array $extra = []): Servicio
    {
        return Servicio::create(array_merge(['name' => 'Servicio D6 '.uniqid(), 'price' => 500, 'duration' => 30, 'is_active' => true], $extra));
    }

    private function cuerpo(Servicio $s, array $extra = []): array
    {
        return array_merge(['name' => $s->name, 'price' => 500, 'duration' => 30], $extra);
    }

    // ------------------------------------------------------------------ precios

    public function test_el_alta_de_un_servicio_registra_su_precio_y_el_de_sus_variantes(): void
    {
        $this->postJson('/servicios', ['name' => 'Alta D6', 'price' => 350, 'duration' => 45,
            'variantes' => [['name' => 'Largo', 'price' => 450]]])->assertCreated();

        $s = Servicio::where('name', 'Alta D6')->sole();
        $fila = BitacoraAccion::where('accion', 'servicio.precio')->where('documento_id', $s->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertNull($fila->antes);
        $this->assertEquals(350, $fila->despues['price']);
        $this->assertEquals(450, array_values($fila->despues['variantes'])[0]['price']);
    }

    public function test_un_cambio_de_precio_base_sin_motivo_se_rechaza_y_no_cambia_nada(): void
    {
        $s = $this->servicio();

        foreach ([[], ['motivo' => ''], ['motivo' => '  '], ['motivo' => 'abc']] as $extra) {
            $this->putJson('/servicios/'.$s->id, $this->cuerpo($s, ['price' => 650] + $extra))
                ->assertStatus(422)->assertJsonValidationErrors('motivo');
        }

        $this->assertEquals(500, $s->fresh()->price);
        $this->assertSame(0, BitacoraAccion::where('accion', 'servicio.precio')->where('documento_id', $s->id)->count());
    }

    public function test_un_cambio_de_precio_base_con_motivo_guarda_antes_y_despues(): void
    {
        $s = $this->servicio();

        $this->putJson('/servicios/'.$s->id, $this->cuerpo($s, ['price' => 650, 'motivo' => 'Ajuste de tarifas de temporada']))->assertOk();

        $this->assertEquals(650, $s->fresh()->price);
        $fila = BitacoraAccion::where('accion', 'servicio.precio')->where('documento_id', $s->id)->sole();
        $this->assertSame('Ajuste de tarifas de temporada', $fila->motivo);
        $this->assertEquals(500, $fila->antes['price']);
        $this->assertEquals(650, $fila->despues['price']);
    }

    public function test_un_cambio_en_el_precio_de_una_variante_exige_motivo_y_se_registra(): void
    {
        $s = $this->servicio();
        $variante = $s->variantes()->create(['name' => 'Corto', 'price' => 300, 'is_active' => true, 'sort_order' => 0]);
        $cuerpo = $this->cuerpo($s, ['variantes' => [['id' => $variante->id, 'name' => 'Corto', 'price' => 340]]]);

        $this->putJson('/servicios/'.$s->id, $cuerpo)->assertStatus(422)->assertJsonValidationErrors('motivo');
        $this->assertEquals(300, $variante->fresh()->price, 'Sin motivo, la variante no cambia.');

        $this->putJson('/servicios/'.$s->id, $cuerpo + ['motivo' => 'Subida de la variante corta'])->assertOk();

        $this->assertEquals(340, $variante->fresh()->price);
        $fila = BitacoraAccion::where('accion', 'servicio.precio')->where('documento_id', $s->id)->sole();
        $this->assertEquals(300, $fila->antes['variantes'][$variante->id]['price']);
        $this->assertEquals(340, $fila->despues['variantes'][$variante->id]['price']);
    }

    public function test_editar_sin_tocar_precios_no_exige_motivo_ni_registra(): void
    {
        $s = $this->servicio();

        $this->putJson('/servicios/'.$s->id, $this->cuerpo($s, ['name' => 'Solo cambia el nombre', 'duration' => 60]))->assertOk();

        $this->assertSame('Solo cambia el nombre', $s->fresh()->name);
        $this->assertSame(0, BitacoraAccion::where('accion', 'servicio.precio')->where('documento_id', $s->id)->count());
    }

    public function test_si_la_bitacora_falla_el_precio_del_servicio_no_cambia(): void
    {
        $s = $this->servicio();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->putJson('/servicios/'.$s->id, $this->cuerpo($s, ['price' => 650, 'motivo' => 'Cambio que debe revertirse']))->assertStatus(500);

        $this->assertEquals(500, $s->fresh()->price);
    }

    // --------------------------------------------------------------------- baja

    public function test_la_baja_sin_motivo_no_desactiva_el_servicio(): void
    {
        $s = $this->servicio();

        foreach ([[], ['motivo' => ''], ['motivo' => 'abc']] as $cuerpo) {
            $this->deleteJson('/servicios/'.$s->id, $cuerpo + ['pin_supervisor' => self::PIN_ALVARO])->assertStatus(422)->assertJsonValidationErrors('motivo');
        }

        $this->assertTrue($s->fresh()->is_active);
        $this->assertSame(0, BitacoraAccion::where('accion', 'servicio.eliminar')->count());
    }

    public function test_la_baja_con_motivo_desactiva_y_queda_en_la_bitacora(): void
    {
        $s = $this->servicio();

        $this->deleteJson('/servicios/'.$s->id, ['motivo' => 'Ya no se ofrece este servicio', 'pin_supervisor' => self::PIN_ALVARO])->assertOk();

        $this->assertFalse($s->fresh()->is_active);
        $this->assertNotNull(Servicio::find($s->id), 'La baja es lógica: el servicio y su historial se conservan.');
        $fila = BitacoraAccion::where('accion', 'servicio.eliminar')->where('documento_id', $s->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertSame('Ya no se ofrece este servicio', $fila->motivo);
        $this->assertSame($s->name, $fila->antes['name']);
        $this->assertTrue($fila->antes['is_active']);
        $this->assertFalse($fila->despues['is_active']);
    }

    public function test_dar_de_baja_dos_veces_no_duplica_el_registro(): void
    {
        $s = $this->servicio();
        $this->deleteJson('/servicios/'.$s->id, ['motivo' => 'Primera baja válida', 'pin_supervisor' => self::PIN_ALVARO])->assertOk();

        $this->deleteJson('/servicios/'.$s->id, ['motivo' => 'Segunda baja repetida', 'pin_supervisor' => self::PIN_ALVARO])->assertOk();

        $this->assertSame(1, BitacoraAccion::where('accion', 'servicio.eliminar')->where('documento_id', $s->id)->count());
    }

    public function test_si_la_bitacora_falla_el_servicio_sigue_activo(): void
    {
        $s = $this->servicio();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->deleteJson('/servicios/'.$s->id, ['motivo' => 'Baja que debe revertirse', 'pin_supervisor' => self::PIN_ALVARO])->assertStatus(500);

        $this->assertTrue($s->fresh()->is_active);
    }

    // ----------------------------------------------------------------- fórmulas

    private function insumo(): Articulo
    {
        return Articulo::create(['producto' => 'Insumo D6 '.uniqid(), 'type' => 'producto_interno', 'precio_c' => 10,
            'existencia_actual' => 0, 'current_volume' => 0, 'stock_min' => 0, 'is_fractionable' => true, 'unit_measure' => 'ml', 'total_volume' => 100]);
    }

    public function test_los_cambios_de_formula_dejan_rastro_con_el_consumo_antes_y_despues(): void
    {
        $s = $this->servicio();
        $insumo = $this->insumo();

        $this->postJson('/formulas', ['service_id' => $s->id, 'item_id' => $insumo->id, 'quantity_used' => 10])->assertCreated();
        $formula = FormulaServicio::where('service_id', $s->id)->sole();
        $this->putJson('/formulas/'.$formula->id, ['quantity_used' => 12, 'motivo' => 'Receta afinada'])->assertOk();
        $this->deleteJson('/formulas/'.$formula->id)->assertOk();

        $filas = BitacoraAccion::where('accion', 'servicio.formula')->where('documento_id', $formula->id)->orderBy('id')->get();
        $this->assertCount(3, $filas);
        $this->assertNull($filas[0]->antes);
        $this->assertEquals(10, $filas[0]->despues['quantity_used']);
        $this->assertEquals(10, $filas[1]->antes['quantity_used']);
        $this->assertEquals(12, $filas[1]->despues['quantity_used']);
        $this->assertSame('Receta afinada', $filas[1]->motivo);
        $this->assertEquals(12, $filas[2]->antes['quantity_used']);
        $this->assertTrue($filas[2]->despues['eliminada']);
        $this->assertSame($s->id, $filas[2]->antes['service_id']);
    }

    public function test_si_la_bitacora_falla_la_formula_no_cambia(): void
    {
        $s = $this->servicio();
        $formula = FormulaServicio::create(['service_id' => $s->id, 'item_id' => $this->insumo()->id, 'quantity_used' => 10, 'sort_order' => 1]);
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->putJson('/formulas/'.$formula->id, ['quantity_used' => 99])->assertStatus(500);

        $this->assertEquals(10, $formula->fresh()->quantity_used);
    }
}
