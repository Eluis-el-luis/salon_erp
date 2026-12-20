<?php

namespace Tests\Feature\Permisos;

use App\Models\Articulo;
use App\Models\Asistencia;
use App\Models\CorridaNomina;
use App\Models\EstructuraSalarial;
use App\Models\FacturaCompra;
use App\Models\Merma;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * D4 (A5): el contador es de SOLO LECTURA en nomina e inventario y no tiene RRHH.
 *
 *  - Lectura (alvaro, admin y contador): /nomina, corrida, colilla, estructuras, ticket legacy,
 *    /inventario, kardex (+ excel y pdf), alertas de caducidad, /mermas y /compras/{id}.
 *  - Captura y escritura (solo admin; alvaro por bypass): /nomina/wizard, previsualizar, procesar,
 *    estructuras (crear y activar), anular corrida, /inventario/comprar, altas/cambios/bajas de
 *    producto, mermas, apertura de kardex, anular compra; y /proveedores completo.
 *  - RRHH (empleados, turnos, ausencias, propinas, dashboard y /asistencia): el contador recibe 403;
 *    /asistencia sigue abierta a alvaro, admin, recepcion y estilista.
 *
 * Fixtures propios, sin depender de datos sembrados. Donde no hay fixture barato (colilla, ticket
 * legacy) o falta el parametro obligatorio (excel/pdf del kardex) se comprueba que la AUTORIZACION
 * pasa (no 401/403, sin redirigir al login): el 404 o el 422 posterior prueba que el middleware cedio.
 */
class ContadorSoloLecturaTest extends TestCase
{
    use DatabaseTransactions;

    private const ID_INEXISTENTE = 999999999;

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'A5 '.$role,
            'email' => uniqid('a5'.$role).'@a5.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A5 '.$role])->id,
            'is_active' => true,
        ]);
    }

    private function articulo(array $extra = []): Articulo
    {
        return Articulo::create(array_merge([
            'producto' => 'Producto A5 '.uniqid(), 'type' => 'producto_venta', 'precio_c' => 100,
            'existencia_actual' => 0, 'current_volume' => 0, 'stock_min' => 0,
        ], $extra));
    }

    private function corrida(string $estado = 'contabilizada'): CorridaNomina
    {
        return CorridaNomina::create([
            'periodo_inicio' => '2026-12-01', 'periodo_fin' => '2026-12-15', 'metodo_pago' => 'efectivo',
            'estado' => $estado, 'total_ingresos' => 1000, 'total_deducciones' => 100, 'total_neto' => 900,
        ]);
    }

    private function factura(): FacturaCompra
    {
        $proveedor = Proveedor::create(['name' => 'Proveedor A5 '.uniqid()]);

        return FacturaCompra::create([
            'provider_id' => $proveedor->id, 'fecha_factura' => '2026-12-01', 'condicion_pago' => 'contado',
            'metodo_pago_contado' => 'efectivo', 'subtotal' => 100, 'total' => 100, 'estado' => 'registrada',
        ]);
    }

    private function estructura(bool $activa = true): EstructuraSalarial
    {
        return EstructuraSalarial::create(['nombre' => 'Estructura A5 '.uniqid(), 'activa' => $activa]);
    }

    /** La autorizacion pasa: ni 401/403 ni redireccion al login (el 200/404/422 posterior es otra capa). */
    private function assertAutorizado(TestResponse $r, string $ruta, string $rol): void
    {
        $this->assertNotContains($r->getStatusCode(), [401, 403], "El rol {$rol} debio pasar la autorizacion de {$ruta}");
        if ($r->isRedirect()) {
            $this->assertStringNotContainsString('/login', (string) $r->headers->get('Location'), "{$rol} fue enviado al login en {$ruta}");
        }
    }

    /**
     * Rutas GET de solo lectura: [metodo, url, 'ok' = debe renderizar 200 | 'pasa' = solo autorizacion].
     *
     * @return list<array{string, string, string}>
     */
    private function rutasDeLectura(): array
    {
        $corrida = $this->corrida();
        $factura = $this->factura();

        return [
            ['get', '/nomina', 'ok'],
            ['get', '/nomina/estructuras', 'ok'],
            ['get', '/nomina/corrida/'.$corrida->id, 'ok'],
            ['get', '/nomina/colilla/'.self::ID_INEXISTENTE, 'pasa'],
            ['get', '/nomina/legacy/'.self::ID_INEXISTENTE.'/ticket', 'pasa'],
            ['get', '/inventario', 'ok'],
            ['get', '/inventario/kardex', 'ok'],
            ['getJson', '/inventario/kardex/excel', 'pasa'],
            ['getJson', '/inventario/kardex/pdf', 'pasa'],
            ['getJson', '/inventario/alertas-caducidad', 'ok'],
            ['get', '/mermas', 'ok'],
            ['get', '/compras/'.$factura->id, 'ok'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function rolesDeLectura(): array
    {
        return ['contador' => ['contador'], 'admin' => ['admin'], 'alvaro' => ['alvaro']];
    }

    /** @return array<string, array{string}> */
    public static function rolesSinLectura(): array
    {
        return ['recepcion' => ['recepcion'], 'estilista' => ['estilista']];
    }

    /** @return array<string, array{string}> */
    public static function rolesConAsistencia(): array
    {
        return ['alvaro' => ['alvaro'], 'admin' => ['admin'], 'recepcion' => ['recepcion'], 'estilista' => ['estilista']];
    }

    // ----------------------------------------------------------------- lectura

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesDeLectura')]
    public function test_contador_admin_y_alvaro_leen_nomina_e_inventario(string $role): void
    {
        $rutas = $this->rutasDeLectura();
        $this->actingAs($this->usuario($role));

        foreach ($rutas as [$metodo, $url, $modo]) {
            $r = $this->{$metodo}($url);
            $this->assertAutorizado($r, $url, $role);
            if ($modo === 'ok') {
                $r->assertOk();
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinLectura')]
    public function test_recepcion_y_estilista_no_leen_nomina_ni_inventario(string $role): void
    {
        $rutas = $this->rutasDeLectura();
        $this->actingAs($this->usuario($role));

        foreach ($rutas as [$metodo, $url]) {
            $this->{$metodo}($url)->assertForbidden();
        }
    }

    public function test_sin_sesion_la_lectura_redirige_al_login(): void
    {
        foreach ($this->rutasDeLectura() as [, $url]) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    // --------------------------------------------- escritura y captura: no contador

    public function test_el_contador_no_escribe_ni_captura_y_no_deja_efectos(): void
    {
        $articulo = $this->articulo(['producto' => 'Original A5']);
        $corrida = $this->corrida();
        $estructura = $this->estructura(true);
        $factura = $this->factura();
        $articulos = Articulo::count();
        $mermas = Merma::count();
        $estructuras = EstructuraSalarial::count();
        $this->actingAs($this->usuario('contador'));

        // Nomina: wizard (captura) y todo lo que escribe.
        $this->get('/nomina/wizard')->assertForbidden();
        $this->postJson('/nomina/previsualizar', [])->assertForbidden();
        $this->postJson('/nomina/procesar', [])->assertForbidden();
        $this->postJson('/nomina/estructuras', [
            'nombre' => 'Intrusa A5',
            'lineas' => [['codigo' => 'FIJO', 'nombre' => 'Fijo', 'tipo' => 'ingreso', 'calculadora' => 'fijo', 'valor' => 1]],
        ])->assertForbidden();
        $this->postJson('/nomina/estructuras/'.$estructura->id.'/toggle')->assertForbidden();
        $this->postJson('/nomina/corrida/'.$corrida->id.'/anular', ['motivo' => 'Intento del contador'])->assertForbidden();

        // Inventario: captura de compra, productos, mermas, apertura del kardex y compras.
        $this->get('/inventario/comprar')->assertForbidden();
        $this->postJson('/inventario/comprar', [])->assertForbidden();
        $this->postJson('/inventario', [
            'producto' => 'Intruso A5', 'type' => 'producto_interno', 'precio_c' => 10, 'stock_min' => 0,
            'is_fractionable' => false, 'unit_measure' => 'und', 'total_volume' => 0,
        ])->assertForbidden();
        $this->putJson('/inventario/'.$articulo->id, ['producto' => 'Cambiado A5', 'precio_c' => 1])->assertForbidden();
        $this->deleteJson('/inventario/'.$articulo->id)->assertForbidden();
        $this->postJson('/mermas', [
            'item_id' => $articulo->id, 'fecha' => '2026-12-01', 'tipo' => 'unidad', 'cantidad' => 1, 'motivo' => 'Intento del contador',
        ])->assertForbidden();
        $this->postJson('/inventario/kardex/apertura', ['item_id' => $articulo->id])->assertForbidden();
        $this->postJson('/compras/'.$factura->id.'/anular', ['motivo' => 'Intento del contador'])->assertForbidden();

        // Proveedores: el contador no entra (ni lectura ni escritura).
        $this->get('/proveedores')->assertForbidden();
        $this->postJson('/proveedores', ['name' => 'Intruso A5'])->assertForbidden();

        // Sin efectos en la base.
        $this->assertSame($articulos, Articulo::count());
        $this->assertSame('Original A5', $articulo->fresh()->producto);
        $this->assertSame($mermas, Merma::count());
        $this->assertSame($estructuras, EstructuraSalarial::count());
        $this->assertTrue((bool) $estructura->fresh()->activa);
        $this->assertSame('contabilizada', $corrida->fresh()->estado);
        $this->assertSame('registrada', $factura->fresh()->estado);
        $this->assertNull(Proveedor::where('name', 'Intruso A5')->first());
    }

    public function test_el_admin_conserva_la_captura_y_la_escritura(): void
    {
        $estructura = $this->estructura(true);
        $this->actingAs($this->usuario('admin'));

        // Captura: la autorizacion pasa (la pantalla puede necesitar datos que este fixture no trae).
        foreach (['/nomina/wizard', '/inventario/comprar', '/proveedores'] as $url) {
            $this->assertAutorizado($this->get($url), $url, 'admin');
        }
        // Escritura real: alternar una estructura.
        $this->post('/nomina/estructuras/'.$estructura->id.'/toggle')->assertRedirect('/nomina/estructuras');
        $this->assertFalse((bool) $estructura->fresh()->activa);
    }

    // ------------------------------------------------------------ RRHH y asistencia

    public function test_el_contador_no_tiene_rrhh_ni_asistencia(): void
    {
        $this->actingAs($this->usuario('contador'));
        $marcas = Asistencia::count();

        foreach (['/rrhh', '/rrhh/turnos', '/rrhh/propinas', '/rrhh/colaborador/1', '/empleados', '/ausencias', '/asistencia'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->postJson('/empleados', [])->assertForbidden();
        $this->postJson('/rrhh/turnos', [])->assertForbidden();
        $this->postJson('/rrhh/propinas', [])->assertForbidden();
        $this->postJson('/ausencias', [])->assertForbidden();
        $this->postJson('/asistencia', ['time_in' => '09:00'])->assertForbidden();

        $this->assertSame($marcas, Asistencia::count(), 'El 403 no debe dejar marcas de asistencia.');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConAsistencia')]
    public function test_alvaro_admin_recepcion_y_estilista_siguen_usando_la_asistencia(string $role): void
    {
        $actor = $this->usuario($role);
        $this->actingAs($actor);

        $this->get('/asistencia')->assertOk();
        // Alvaro, admin y recepcion marcan a otro (user_id): sin destino responde 422; el estilista, la propia.
        $r = $this->postJson('/asistencia', ['time_in' => '09:00']);
        $this->assertAutorizado($r, 'POST /asistencia', $role);
        if ($role === 'estilista') {
            $r->assertOk();
            $this->assertSame(1, Asistencia::where('user_id', $actor->id)->whereDate('date', today())->count());
        }
    }

    // ------------------------------------------------------------------- menu

    public function test_el_menu_del_contador_muestra_solo_lectura_y_nada_de_rrhh(): void
    {
        $this->actingAs($this->usuario('contador'));
        $r = $this->get('/historial-ventas')->assertOk();

        foreach (['/nomina', '/nomina/estructuras', '/inventario', '/inventario/kardex', '/mermas'] as $url) {
            $r->assertSee('href="'.url($url).'"', false);
        }
        foreach ([
            '/inventario/comprar', '/proveedores', '/servicios', '/formulas', '/backups',
            '/rrhh', '/empleados', '/rrhh/turnos', '/asistencia', '/ausencias', '/rrhh/propinas',
        ] as $url) {
            $r->assertDontSee('href="'.url($url).'"', false);
        }
    }

    public function test_el_menu_del_admin_muestra_todo(): void
    {
        $this->actingAs($this->usuario('admin'));
        $r = $this->get('/historial-ventas')->assertOk();

        foreach ([
            '/nomina', '/nomina/estructuras', '/inventario', '/inventario/kardex', '/mermas', '/inventario/comprar', '/proveedores',
            '/rrhh', '/empleados', '/rrhh/turnos', '/asistencia', '/ausencias', '/rrhh/propinas',
        ] as $url) {
            $r->assertSee('href="'.url($url).'"', false);
        }
    }

    // ------------------------------------------------------------------ vistas

    public function test_inventario_no_trae_controles_de_escritura_para_el_contador(): void
    {
        $articulo = $this->articulo();

        $this->actingAs($this->usuario('contador'));
        $this->get('/inventario')->assertOk()
            ->assertSee($articulo->producto)
            ->assertDontSee('@click="openCreateModal()"', false)
            ->assertDontSee('+ Nuevo Producto')
            ->assertDontSee('@click="editProduct(', false)
            ->assertDontSee('@click="deleteProduct(', false)
            ->assertDontSee('Registrar Nuevo Producto')
            ->assertDontSee('Guardar Producto');

        $this->actingAs($this->usuario('admin'));
        $this->get('/inventario')->assertOk()
            ->assertSee('@click="openCreateModal()"', false)
            ->assertSee('+ Nuevo Producto')
            ->assertSee('@click="editProduct(', false)
            ->assertSee('@click="deleteProduct('.$articulo->id.')"', false)
            ->assertSee('Registrar Nuevo Producto')
            ->assertSee('Guardar Producto');
    }

    public function test_mermas_y_kardex_no_traen_formularios_para_el_contador(): void
    {
        // Con existencia y sin kardex previo, el kardex ofrece la apertura de saldo.
        $articulo = $this->articulo(['existencia_actual' => 5]);

        $this->actingAs($this->usuario('contador'));
        $this->get('/mermas')->assertOk()
            ->assertSee('Historial de Mermas')
            ->assertDontSee('Registrar Merma')
            ->assertDontSee('action="'.url('/mermas').'"', false);
        $this->get('/inventario/kardex?item_id='.$articulo->id)->assertOk()
            ->assertSee($articulo->producto)
            ->assertDontSee('Registrar saldo de apertura');

        $this->actingAs($this->usuario('admin'));
        $this->get('/mermas')->assertOk()
            ->assertSee('Registrar Merma')
            ->assertSee('action="'.url('/mermas').'"', false);
        $this->get('/inventario/kardex?item_id='.$articulo->id)->assertOk()
            ->assertSee('Registrar saldo de apertura');
    }

    public function test_nomina_y_compras_no_traen_controles_de_escritura_para_el_contador(): void
    {
        $corrida = $this->corrida('contabilizada');
        $estructura = $this->estructura(true);
        $factura = $this->factura();

        $this->actingAs($this->usuario('contador'));
        $this->get('/nomina')->assertOk()
            ->assertSee('Nómina Corporativa')
            ->assertDontSee('Nueva Corrida (Wizard)')
            ->assertDontSee('href="/nomina/wizard"', false);
        $this->get('/nomina/corrida/'.$corrida->id)->assertOk()
            ->assertSee('Corrida de Nómina #'.$corrida->id)
            ->assertDontSee('Zona de Reversión')
            ->assertDontSee('/nomina/corrida/'.$corrida->id.'/anular', false);
        $this->get('/nomina/estructuras')->assertOk()
            ->assertSee($estructura->nombre)
            ->assertDontSee('Nueva Estructura')
            ->assertDontSee('action="/nomina/estructuras"', false)
            ->assertDontSee('/nomina/estructuras/'.$estructura->id.'/toggle', false);
        $this->get('/compras/'.$factura->id)->assertOk()
            ->assertDontSee('Anular Compra')
            ->assertDontSee('Confirmar Anulación')
            ->assertDontSee('href="'.url('/proveedores').'"', false)
            ->assertDontSee('href="'.route('proveedores.show', $factura->provider_id).'"', false);

        $this->actingAs($this->usuario('admin'));
        $this->get('/nomina')->assertOk()->assertSee('Nueva Corrida (Wizard)');
        $this->get('/nomina/corrida/'.$corrida->id)->assertOk()
            ->assertSee('Zona de Reversión')
            ->assertSee('/nomina/corrida/'.$corrida->id.'/anular', false);
        $this->get('/nomina/estructuras')->assertOk()
            ->assertSee('Nueva Estructura')
            ->assertSee('/nomina/estructuras/'.$estructura->id.'/toggle', false);
        $this->get('/compras/'.$factura->id)->assertOk()
            ->assertSee('Anular Compra')
            ->assertSee('Confirmar Anulación')
            ->assertSee('href="'.route('proveedores.show', $factura->provider_id).'"', false);
    }
}
