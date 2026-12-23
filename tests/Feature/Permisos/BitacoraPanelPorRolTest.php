<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\BitacoraService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * D4: GET /panel/api/bitacora. Alvaro ve todo; el contador solo lo contable y ejecutado
 * (el alcance se aplica en el servidor, aunque pida otros filtros). Los demas roles, 403.
 */
class BitacoraPanelPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'D4 '.$role, 'email' => uniqid('d4'.$role).'@d4.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'D4 '.$role])->id, 'is_active' => true,
        ]);
    }

    /** Una fila contable ejecutada, una operativa ejecutada, una contable con PIN fallido y una operativa fallida. */
    private function sembrar(Usuario $actor): void
    {
        $this->actingAs($actor);
        $b = app(BitacoraService::class);
        $b->registrar('asiento.manual', ['documento_tipo' => 'asiento', 'documento_id' => 7, 'motivo' => 'Ajuste D4 contable', 'despues' => ['total' => 10]]);
        $b->registrar('descuento.manual', ['documento_tipo' => 'venta', 'documento_id' => 8, 'motivo' => 'Descuento D4 operativo']);
        $b->registrar('venta.anular', ['resultado' => 'pin_fallido', 'documento_tipo' => 'venta', 'documento_id' => 9]);
        $b->registrar('producto.eliminar', ['resultado' => 'pin_fallido', 'documento_tipo' => 'articulo', 'documento_id' => 10]);
    }

    #[DataProvider('rolesSinAcceso')]
    public function test_los_demas_roles_reciben_403(string $role): void
    {
        $this->actingAs($this->usuario($role));

        $this->getJson('/panel/api/bitacora')->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function rolesSinAcceso(): array
    {
        return ['admin' => ['admin'], 'recepcion' => ['recepcion'], 'estilista' => ['estilista']];
    }

    public function test_sin_sesion_responde_401(): void
    {
        $this->getJson('/panel/api/bitacora')->assertUnauthorized();
    }

    public function test_alvaro_ve_todo_incluidos_los_pin_fallidos(): void
    {
        $alvaro = $this->usuario('alvaro');
        $this->sembrar($alvaro);

        $r = $this->getJson('/panel/api/bitacora?rango=hoy')->assertOk();

        $acciones = collect($r->json('items'))->pluck('accion')->all();
        foreach (['asiento.manual', 'descuento.manual', 'venta.anular', 'producto.eliminar'] as $esperada) {
            $this->assertContains($esperada, $acciones);
        }
        $this->assertTrue($r->json('puede_filtrar_ambito'));
        // Álvaro recibe el catálogo completo como opciones de filtro (41 acciones: a las 28 anteriores se suman las 12 acciones
        // de dinero e inventario del 2026-12-22: cambio.operar, banco.movimiento, venta.crear, venta.cobrar, compra.registrar,
        // compra.anular, cxp.abono, retiro.registrar, gasto.registrar, adelanto.crear, nomina.procesar y propina.registrar;
        // y caja.reconteo, el reconteo autorizado de un arqueo congelado; 42 desde la fase 2a: banco.metodo_pago).
        $this->assertCount(42, $r->json('acciones'));
        $this->assertCount(count(config('bitacora.acciones')), $r->json('acciones'));
    }

    public function test_el_contador_solo_recibe_lo_contable_ejecutado(): void
    {
        $this->sembrar($this->usuario('alvaro'));
        $this->actingAs($this->usuario('contador'));

        $r = $this->getJson('/panel/api/bitacora?rango=hoy')->assertOk();

        $items = collect($r->json('items'));
        $this->assertSame(['asiento.manual'], $items->pluck('accion')->all());
        $this->assertSame(['contable'], $items->pluck('ambito')->unique()->values()->all());
        $this->assertSame(['ejecutada'], $items->pluck('resultado')->unique()->values()->all());
        $this->assertFalse($r->json('puede_filtrar_ambito'));
        // Las opciones de filtro tampoco revelan acciones operativas.
        $this->assertSame([], collect($r->json('acciones'))->pluck('clave')->intersect(['descuento.manual', 'producto.eliminar', 'cita.estado', 'caja.abrir'])->values()->all());
    }

    public function test_el_contador_no_amplia_su_alcance_con_filtros(): void
    {
        $this->sembrar($this->usuario('alvaro'));
        $this->actingAs($this->usuario('contador'));

        foreach (['?ambito=operativo', '?resultado=pin_fallido', '?accion=descuento.manual', '?accion=venta.anular&resultado=pin_fallido&ambito=operativo'] as $consulta) {
            $items = $this->getJson('/panel/api/bitacora'.$consulta.'&rango=hoy')->assertOk()->json('items');
            foreach ($items as $fila) {
                $this->assertSame('contable', $fila['ambito'], $consulta);
                $this->assertSame('ejecutada', $fila['resultado'], $consulta);
            }
        }
    }

    public function test_enlace_y_detalle_del_documento_para_el_contador(): void
    {
        $this->sembrar($this->usuario('alvaro'));
        $this->actingAs($this->usuario('contador'));

        $fila = $this->getJson('/panel/api/bitacora?rango=hoy')->json('items.0');

        $this->assertSame(url('/asientos/7'), $fila['enlace']);
        $this->assertSame('Ajuste D4 contable', $fila['motivo']);
        $this->assertEquals(10, $fila['despues']['total']);
    }

    #[DataProvider('rolesConDashboard')]
    public function test_el_panel_renderiza_la_pestana_bitacora_con_el_texto_de_su_rol(string $role, string $texto): void
    {
        $this->actingAs($this->usuario($role));

        $this->get('/')->assertOk()
            ->assertSee('bitacoraPanel(', false)
            ->assertSee('Bitácora')
            ->assertSee($texto);
    }

    /** @return array<string, array{string, string}> */
    public static function rolesConDashboard(): array
    {
        return [
            'alvaro' => ['alvaro', 'todas las acciones sensibles'],
            'contador' => ['contador', 'Acciones contables'],
        ];
    }

    public function test_la_paginacion_por_cursor_no_repite_ni_pierde_filas(): void
    {
        $alvaro = $this->usuario('alvaro');
        $this->actingAs($alvaro);
        $b = app(BitacoraService::class);
        foreach (range(1, 5) as $i) {
            $b->registrar('cita.estado', ['documento_tipo' => 'cita', 'documento_id' => $i]);
        }
        $total = BitacoraAccion::where('accion', 'cita.estado')->count();

        $vistos = [];
        $cursor = null;
        do {
            $url = '/panel/api/bitacora?rango=hoy&accion=cita.estado&limite=2'.($cursor ? '&cursor='.$cursor : '');
            $r = $this->getJson($url)->assertOk();
            $vistos = array_merge($vistos, collect($r->json('items'))->pluck('id')->all());
            $cursor = $r->json('siguiente');
        } while ($cursor);

        $this->assertCount($total, $vistos);
        $this->assertSame($vistos, array_values(array_unique($vistos)));
        $ordenados = $vistos;
        rsort($ordenados);
        $this->assertSame($ordenados, $vistos, 'Orden descendente por id.');
    }
}
