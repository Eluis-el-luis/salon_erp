<?php

namespace Tests\Feature\Permisos;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A7: coherencia entre el menu de navegacion (layouts/app.blade.php) y las rutas.
 *
 * Para cada rol se renderiza una pagina que ese rol puede ver, se extraen TODOS los enlaces
 * internos del <nav> (logo, Dashboard y los grupos del menu; se ignoran #, javascript:, mailto:,
 * URLs externas y el logout, que es un formulario POST) y se hace GET autenticado con ese rol.
 * Un enlace del menu NUNCA debe dar 403/401 ni redirigir al login.
 *
 * Un 500 por falta de datos sembrados (moneda base NIO, etc.) o un 404 no cuentan como fallo: lo
 * que se prueba es la AUTORIZACION, no que la pagina renderice con una base vacia.
 *
 * EXCEPCIONES CONOCIDAS (lista explicita, ver EXCEPCIONES): enlaces que el menu muestra pero la ruta
 * niega, a la espera de una decision de Alvaro. Cada excepcion se afirma ademas como REAL (sigue dando
 * 403 y el menu sigue mostrandola): cuando se decida, hay que retirarla de la lista y este test lo exige.
 */
class MenuCoherenteConRutasTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * rol => [rutas que el menu muestra y la ruta niega con 403].
     *
     * recepcion => /caja-chica: docs/REQUISITOS-Y-DECISIONES.md §7 pregunta 2 [V-ALV] (acceso de recepcion
     * a caja chica). Hoy el menu la muestra a recepcion, pero la ruta es role:admin,contador,alvaro.
     * NO se cambia la politica hasta que Alvaro responda.
     *
     * @var array<string, list<string>>
     */
    private const EXCEPCIONES = [
        'recepcion' => ['/caja-chica'],
    ];

    /** Pagina que cada rol puede renderizar sin datos sembrados. */
    private const PAGINA_BASE = [
        'alvaro' => '/historial-ventas',
        'admin' => '/historial-ventas',
        'contador' => '/historial-ventas',
        'recepcion' => '/historial-ventas',
        'estilista' => '/agenda',
    ];

    /** A donde lleva el logo de cada rol (igual que la redireccion de login). */
    private const LOGO = [
        'alvaro' => '/',
        'admin' => '/bancos',
        'contador' => '/',
        'recepcion' => '/pos',
        'estilista' => '/agenda',
    ];

    /**
     * Rutas que el menu NO debe mostrar a cada rol (representativas, el rol no puede usarlas).
     *
     * @var array<string, list<string>>
     */
    private const NO_DEBE_MOSTRAR = [
        'alvaro' => [],
        'admin' => ['/', '/retiros', '/contabilidad', '/contabilidad/mayor', '/contabilidad/resultados', '/contabilidad/balance', '/catalogo', '/asientos', '/periodos', '/aprobaciones'],
        'contador' => ['/agenda', '/clientes', '/empleados', '/asistencia', '/rrhh', '/rrhh/turnos', '/ausencias', '/rrhh/propinas', '/servicios', '/formulas', '/proveedores', '/backups', '/inventario/comprar', '/aprobaciones'],
        'recepcion' => ['/', '/bancos', '/reportes', '/retiros', '/contabilidad', '/inventario', '/nomina', '/empleados', '/proveedores', '/cuentas-por-pagar', '/servicios', '/backups', '/aprobaciones'],
        'estilista' => ['/', '/clientes', '/retiros', '/nomina', '/nomina/estructuras', '/pos', '/caja/arqueo', '/inventario', '/bancos', '/contabilidad', '/rrhh', '/empleados', '/caja-chica', '/aprobaciones'],
    ];

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'A7 '.$role,
            'email' => uniqid('a7'.$role).'@a7.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A7 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        return [
            'alvaro' => ['alvaro'], 'admin' => ['admin'], 'contador' => ['contador'],
            'recepcion' => ['recepcion'], 'estilista' => ['estilista'],
        ];
    }

    /**
     * Rutas internas (solo path, sin query ni fragmento) de los <a href> del <nav>, en orden de
     * aparicion y sin duplicados. El primero es el logo.
     *
     * @return list<string>
     */
    private function enlacesDelMenu(string $html): array
    {
        $this->assertSame(1, preg_match('/<nav\b.*?<\/nav>/s', $html, $nav), 'El layout no trae <nav>.');
        // `\shref` excluye los `:href` de Alpine (plantilla de notificaciones, sin URL real).
        preg_match_all('/<a\b[^>]*?\shref="([^"]*)"/s', $nav[0], $m);

        $hostPropio = parse_url(url('/'), PHP_URL_HOST);
        $rutas = [];
        foreach ($m[1] as $href) {
            $href = html_entity_decode(trim($href));
            if ($href === '' || $href[0] === '#' || preg_match('/^(javascript|mailto|tel):/i', $href)) {
                continue;
            }
            $host = parse_url($href, PHP_URL_HOST);
            if ($host !== null && $host !== $hostPropio) {
                continue; // URL externa
            }
            $path = parse_url($href, PHP_URL_PATH) ?: '/';
            if ($path !== '/') {
                $path = rtrim($path, '/');
            }
            if ($path === '/logout') {
                continue;
            }
            $rutas[$path] = $path;
        }

        return array_values($rutas);
    }

    private function menuDe(string $role): array
    {
        $r = $this->get(self::PAGINA_BASE[$role]);
        $r->assertOk();

        return $this->enlacesDelMenu($r->getContent());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_ningun_enlace_del_menu_da_403_ni_manda_al_login(string $role): void
    {
        $this->actingAs($this->usuario($role));
        $enlaces = $this->menuDe($role);

        $this->assertNotEmpty($enlaces, "El menu de {$role} no trae enlaces.");
        $this->assertContains(self::LOGO[$role], $enlaces, "El logo de {$role} debe estar entre los enlaces.");

        $fallos = [];
        foreach ($enlaces as $path) {
            if (in_array($path, self::EXCEPCIONES[$role] ?? [], true)) {
                continue; // excepcion conocida: se afirma aparte
            }
            $r = $this->get($path);
            $status = $r->getStatusCode();
            // 500 (falta de datos sembrados) y 404 no son fallos de autorizacion.
            if (in_array($status, [401, 403], true)) {
                $fallos[] = "{$path} -> {$status}";
            } elseif ($r->isRedirect() && str_contains((string) $r->headers->get('Location'), '/login')) {
                $fallos[] = "{$path} -> redirige a /login";
            }
        }

        $this->assertSame([], $fallos, "El menu de {$role} muestra enlaces que la ruta niega: ".implode('; ', $fallos));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_el_logo_apunta_a_la_pagina_de_inicio_del_rol(string $role): void
    {
        $this->actingAs($this->usuario($role));
        $enlaces = $this->menuDe($role);

        $this->assertSame(self::LOGO[$role], $enlaces[0], "El logo de {$role} debe apuntar a ".self::LOGO[$role]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_el_menu_no_muestra_rutas_que_el_rol_no_puede_usar(string $role): void
    {
        $this->actingAs($this->usuario($role));
        $enlaces = $this->menuDe($role);

        $indebidos = array_values(array_intersect($enlaces, self::NO_DEBE_MOSTRAR[$role]));
        $this->assertSame([], $indebidos, "El menu de {$role} no debe mostrar: ".implode(', ', $indebidos));
    }

    public function test_alvaro_ve_el_dashboard_y_las_aprobaciones(): void
    {
        $this->actingAs($this->usuario('alvaro'));
        $enlaces = $this->menuDe('alvaro');

        foreach (['/', '/aprobaciones', '/retiros', '/contabilidad', '/catalogo'] as $url) {
            $this->assertContains($url, $enlaces, "Alvaro debe ver {$url} en el menu.");
        }
    }

    public function test_admin_no_tiene_enlace_al_dashboard_y_su_logo_va_a_bancos(): void
    {
        $this->actingAs($this->usuario('admin'));
        $r = $this->get('/historial-ventas')->assertOk();

        // Sin enlace a la raiz ni al Dashboard.
        $r->assertDontSee('href="'.url('/').'"', false);
        $r->assertDontSee('href="'.rtrim(url('/'), '/').'/"', false);
        $r->assertDontSee('<a href="/"', false); // el logo usa ruta relativa
        preg_match('/<nav\b.*?<\/nav>/s', $r->getContent(), $nav);
        $this->assertSame(0, preg_match('/>\s*Dashboard\s*</', $nav[0]), 'El menu de admin no debe traer el enlace "Dashboard".');
        $this->assertNotContains('/', $this->enlacesDelMenu($r->getContent()));
        // El logo (primer enlace) va a /bancos, igual que la redireccion de login.
        $r->assertSee('<a href="/bancos" class="flex items-center space-x-3 shrink-0">', false);
        // Y la raiz sigue prohibida para admin (por eso el enlace no debe existir).
        $this->get('/')->assertForbidden();
    }

    public function test_el_dashboard_sigue_visible_para_alvaro_y_contador(): void
    {
        foreach (['alvaro', 'contador'] as $role) {
            $this->actingAs($this->usuario($role));
            $r = $this->get('/historial-ventas')->assertOk();
            $this->assertMatchesRegularExpression('/<a href="'.preg_quote(url('/'), '/').'"[^>]*>\s*<svg.*?<\/svg>\s*Dashboard\s*<\/a>/s', $r->getContent(), "{$role} debe ver el enlace Dashboard.");
        }
    }

    public function test_la_pagina_403_no_manda_a_un_rol_a_una_ruta_prohibida(): void
    {
        $this->actingAs($this->usuario('admin'));
        $r = $this->get('/retiros')->assertForbidden();

        $r->assertDontSee('href="'.url('/').'"', false);
        $r->assertSee('href="'.url('/bancos').'"', false);
    }

    /**
     * EXCEPCIONES CONOCIDAS: siguen siendo reales. Si alguna deja de dar 403 o el menu deja de
     * mostrarla, hay que retirarla de EXCEPCIONES (decision [V-ALV] pregunta 2 tomada).
     */
    public function test_las_excepciones_conocidas_siguen_siendo_reales(): void
    {
        foreach (self::EXCEPCIONES as $role => $rutas) {
            $this->actingAs($this->usuario($role));
            $enlaces = $this->menuDe($role);
            foreach ($rutas as $ruta) {
                $this->assertContains($ruta, $enlaces, "La excepcion {$role} {$ruta} ya no esta en el menu: retirela de EXCEPCIONES.");
                $this->get($ruta)->assertForbidden();
            }
        }
    }
}
