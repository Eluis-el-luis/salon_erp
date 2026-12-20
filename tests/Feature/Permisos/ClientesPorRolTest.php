<?php

namespace Tests\Feature\Permisos;

use App\Models\Cita;
use App\Models\Cliente;
use App\Models\ClienteGrupo;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * D3 (A4): clientes. estilista y contador no tienen modulo (403 en web y API);
 * recepcion ve, crea y edita SOLO contacto (grupo y credito enviados se ignoran sin 403 ni 422)
 * y no borra; admin y alvaro hacen todo (el borrado conserva sus guardas: 422 con facturas o citas).
 * Fixtures propios, sin depender de datos sembrados.
 */
class ClientesPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'A4 '.$role,
            'email' => uniqid('a4'.$role).'@a4.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A4 '.$role])->id,
            'is_active' => true,
        ]);
    }

    private function cliente(array $extra = []): Cliente
    {
        return Cliente::create(array_merge(['name' => 'Cliente A4 '.uniqid()], $extra));
    }

    private function grupo(string $nombre): ClienteGrupo
    {
        return ClienteGrupo::create(['name' => 'Grupo A4 '.$nombre.' '.uniqid(), 'discount_percent' => 5]);
    }

    /** @return array<string, array{string}> */
    public static function rolesConModulo(): array
    {
        return ['alvaro' => ['alvaro'], 'admin' => ['admin'], 'recepcion' => ['recepcion']];
    }

    /** @return array<string, array{string}> */
    public static function rolesSinModulo(): array
    {
        return ['estilista' => ['estilista'], 'contador' => ['contador']];
    }

    /** @return array<string, array{string}> */
    public static function rolesQueBorran(): array
    {
        return ['alvaro' => ['alvaro'], 'admin' => ['admin']];
    }

    // ------------------------------------------------------------------ lectura

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConModulo')]
    public function test_alvaro_admin_y_recepcion_ven_el_directorio_y_el_perfil(string $role): void
    {
        $cliente = $this->cliente();
        $this->actingAs($this->usuario($role));

        $this->get('/clientes')->assertOk()->assertSee($cliente->name);
        $this->get('/clientes/'.$cliente->id)->assertOk()->assertSee($cliente->name);
        $this->getJson('/api/clients')->assertOk();
        $this->getJson('/api/clients/'.$cliente->id)->assertOk()->assertJsonPath('cliente.name', $cliente->name);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinModulo')]
    public function test_estilista_y_contador_no_leen_clientes(string $role): void
    {
        $cliente = $this->cliente(['name' => 'Dato A4 privado']);
        $this->actingAs($this->usuario($role));

        $this->get('/clientes')->assertForbidden()->assertDontSee('Dato A4 privado');
        $this->get('/clientes/'.$cliente->id)->assertForbidden();
        $this->getJson('/api/clients')->assertForbidden();
        $this->getJson('/api/clients/'.$cliente->id)->assertForbidden()->assertDontSee('Dato A4 privado');
    }

    public function test_sin_sesion_la_web_redirige_y_la_api_responde_401(): void
    {
        $cliente = $this->cliente();

        $this->get('/clientes')->assertRedirect('/login');
        $this->get('/clientes/'.$cliente->id)->assertRedirect('/login');
        $this->getJson('/api/clients')->assertUnauthorized();
        $this->getJson('/api/clients/'.$cliente->id)->assertUnauthorized();
        $this->postJson('/api/clients', ['name' => 'Intruso A4'])->assertUnauthorized();
        $this->putJson('/api/clients/'.$cliente->id, ['name' => 'Intruso A4'])->assertUnauthorized();
        $this->deleteJson('/api/clients/'.$cliente->id)->assertUnauthorized();
        $this->assertDatabaseMissing('clients', ['name' => 'Intruso A4']);
        $this->assertNotNull(Cliente::find($cliente->id));
    }

    // -------------------------------------------------------------------- crear

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConModulo')]
    public function test_alvaro_admin_y_recepcion_crean_clientes_con_contacto(string $role): void
    {
        $this->actingAs($this->usuario($role));
        $antes = Cliente::count();
        $contacto = [
            'phone' => '8888-0000', 'email' => 'contacto@a4.test', 'address' => 'Managua',
            'birthday' => '1990-05-10', 'notes' => 'Nota A4',
        ];

        $this->postJson('/clientes', ['name' => 'Web A4 '.$role] + $contacto)->assertOk();
        $this->postJson('/api/clients', ['name' => 'Api A4 '.$role] + $contacto)->assertOk();

        $this->assertSame($antes + 2, Cliente::count());
        foreach (['Web A4 ', 'Api A4 '] as $prefijo) {
            $creado = Cliente::where('name', $prefijo.$role)->firstOrFail();
            $this->assertSame('8888-0000', $creado->phone);
            $this->assertSame('contacto@a4.test', $creado->email);
            $this->assertSame('Managua', $creado->address);
            $this->assertSame('1990-05-10', $creado->birthday->format('Y-m-d'));
            $this->assertSame('Nota A4', $creado->notes);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinModulo')]
    public function test_estilista_y_contador_no_crean_clientes(string $role): void
    {
        $this->actingAs($this->usuario($role));
        $antes = Cliente::count();

        $this->postJson('/clientes', ['name' => 'Web A4 intruso'])->assertForbidden();
        $this->postJson('/api/clients', ['name' => 'Api A4 intruso'])->assertForbidden();

        $this->assertSame($antes, Cliente::count());
    }

    public function test_recepcion_que_manda_grupo_y_credito_crea_sin_error_y_se_ignoran(): void
    {
        $grupo = $this->grupo('VIP');
        $this->actingAs($this->usuario('recepcion'));
        $financieros = ['customer_group_id' => $grupo->id, 'credit_limit' => 5000, 'credit_days' => 30];

        $this->postJson('/clientes', ['name' => 'Web A4 rec'] + $financieros)->assertOk();
        $this->postJson('/api/clients', ['name' => 'Api A4 rec'] + $financieros)->assertOk();
        // Valores que fallarian la validacion financiera tampoco producen 422 para recepcion.
        $this->postJson('/clientes', ['name' => 'Web A4 rec invalido', 'customer_group_id' => 999999999, 'credit_limit' => -5, 'credit_days' => 9999])->assertOk();

        foreach (['Web A4 rec', 'Api A4 rec', 'Web A4 rec invalido'] as $nombre) {
            $creado = Cliente::where('name', $nombre)->firstOrFail();
            $this->assertNull($creado->customer_group_id, $nombre);
            $this->assertNull($creado->credit_limit, $nombre);
            $this->assertSame(0, $creado->credit_days, $nombre);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueBorran')]
    public function test_admin_y_alvaro_guardan_grupo_y_credito_al_crear(string $role): void
    {
        $grupo = $this->grupo('VIP');
        $this->actingAs($this->usuario($role));
        $financieros = ['customer_group_id' => $grupo->id, 'credit_limit' => 5000, 'credit_days' => 30];

        $this->postJson('/clientes', ['name' => 'Web A4 fin '.$role] + $financieros)->assertOk();
        $this->postJson('/api/clients', ['name' => 'Api A4 fin '.$role] + $financieros)->assertOk();

        foreach (['Web A4 fin ', 'Api A4 fin '] as $prefijo) {
            $creado = Cliente::where('name', $prefijo.$role)->firstOrFail();
            $this->assertSame($grupo->id, $creado->customer_group_id);
            $this->assertSame(5000.0, $creado->credit_limit);
            $this->assertSame(30, $creado->credit_days);
        }
    }

    // ------------------------------------------------------------------- editar

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinModulo')]
    public function test_estilista_y_contador_no_editan_clientes(string $role): void
    {
        $cliente = $this->cliente(['phone' => '1111']);
        $antes = $cliente->fresh()->only(['name', 'phone', 'credit_limit', 'credit_days']);
        $this->actingAs($this->usuario($role));

        $this->putJson('/clientes/'.$cliente->id, ['name' => 'Cambiado A4', 'phone' => '9999'])->assertForbidden();
        $this->putJson('/api/clients/'.$cliente->id, ['name' => 'Cambiado A4', 'phone' => '9999'])->assertForbidden();
        $this->patchJson('/api/clients/'.$cliente->id, ['name' => 'Cambiado A4'])->assertForbidden();

        $this->assertSame($antes, $cliente->fresh()->only(['name', 'phone', 'credit_limit', 'credit_days']));
    }

    public function test_recepcion_edita_contacto_y_los_campos_financieros_enviados_se_ignoran(): void
    {
        $grupoActual = $this->grupo('Actual');
        $grupoNuevo = $this->grupo('Nuevo');
        $this->actingAs($this->usuario('recepcion'));

        foreach (['/clientes/', '/api/clients/'] as $base) {
            $cliente = $this->cliente(['customer_group_id' => $grupoActual->id, 'credit_limit' => 1000, 'credit_days' => 15]);

            $this->putJson($base.$cliente->id, [
                'name' => 'Editado A4', 'phone' => '7777', 'email' => 'editado@a4.test', 'address' => 'Leon',
                'birthday' => '1985-01-02', 'notes' => 'Editada',
                'customer_group_id' => $grupoNuevo->id, 'credit_limit' => 99999, 'credit_days' => 99,
            ])->assertOk();

            $despues = $cliente->fresh();
            $this->assertSame('Editado A4', $despues->name, $base);
            $this->assertSame('7777', $despues->phone, $base);
            $this->assertSame('editado@a4.test', $despues->email, $base);
            $this->assertSame('Leon', $despues->address, $base);
            $this->assertSame('1985-01-02', $despues->birthday->format('Y-m-d'), $base);
            $this->assertSame('Editada', $despues->notes, $base);
            // Los campos financieros enviados no cambian nada.
            $this->assertSame($grupoActual->id, $despues->customer_group_id, $base);
            $this->assertSame(1000.0, $despues->credit_limit, $base);
            $this->assertSame(15, $despues->credit_days, $base);
        }
    }

    public function test_recepcion_que_edita_solo_contacto_no_pone_los_dias_de_credito_en_cero(): void
    {
        $grupo = $this->grupo('Actual');
        $cliente = $this->cliente(['customer_group_id' => $grupo->id, 'credit_limit' => 2500, 'credit_days' => 20]);
        $this->actingAs($this->usuario('recepcion'));

        // Sin ningun campo financiero en la peticion: tambien se conservan los existentes.
        $this->putJson('/clientes/'.$cliente->id, ['name' => 'Solo contacto A4', 'phone' => '6666'])->assertOk();
        // Con credito invalido: no hay 422 por esos campos y siguen intactos.
        $this->putJson('/api/clients/'.$cliente->id, ['name' => 'Solo contacto A4 b', 'credit_days' => 9999, 'credit_limit' => 'abc', 'customer_group_id' => 999999999])->assertOk();

        $despues = $cliente->fresh();
        $this->assertSame('Solo contacto A4 b', $despues->name);
        $this->assertSame($grupo->id, $despues->customer_group_id);
        $this->assertSame(2500.0, $despues->credit_limit);
        $this->assertSame(20, $despues->credit_days);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueBorran')]
    public function test_admin_y_alvaro_si_cambian_grupo_y_credito(string $role): void
    {
        $grupoActual = $this->grupo('Actual');
        $grupoNuevo = $this->grupo('Nuevo');
        $this->actingAs($this->usuario($role));

        foreach (['/clientes/', '/api/clients/'] as $base) {
            $cliente = $this->cliente(['customer_group_id' => $grupoActual->id, 'credit_limit' => 1000, 'credit_days' => 15]);

            $this->putJson($base.$cliente->id, [
                'name' => 'Editado A4', 'customer_group_id' => $grupoNuevo->id, 'credit_limit' => 7000, 'credit_days' => 45,
            ])->assertOk();

            $despues = $cliente->fresh();
            $this->assertSame($grupoNuevo->id, $despues->customer_group_id, $base);
            $this->assertSame(7000.0, $despues->credit_limit, $base);
            $this->assertSame(45, $despues->credit_days, $base);
        }
    }

    // -------------------------------------------------------------------- borrar

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueBorran')]
    public function test_admin_y_alvaro_borran_un_cliente_sin_ventas_ni_citas(string $role): void
    {
        $this->actingAs($this->usuario($role));
        $web = $this->cliente();
        $api = $this->cliente();

        $this->deleteJson('/clientes/'.$web->id)->assertOk();
        $this->deleteJson('/api/clients/'.$api->id)->assertOk();

        $this->assertSoftDeleted('clients', ['id' => $web->id]);
        $this->assertSoftDeleted('clients', ['id' => $api->id]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueBorran')]
    public function test_admin_y_alvaro_conservan_la_guarda_de_facturas_y_citas(string $role): void
    {
        $actor = $this->usuario($role);
        $conFactura = $this->cliente();
        Venta::create([
            'cashier_id' => $actor->id, 'client_id' => $conFactura->id,
            'subtotal' => 1000, 'discount' => 0, 'total' => 1000, 'status' => Venta::ESTADO_EMITIDA,
        ]);
        $conCita = $this->cliente();
        Cita::create([
            'client_id' => $conCita->id,
            'service_id' => Servicio::create(['name' => 'Servicio A4 '.uniqid(), 'price' => 100, 'duration' => 45, 'is_active' => true])->id,
            'appointment_date' => '2026-12-01 10:00:00', 'duration_minutes' => 45, 'status' => 'pendiente',
        ]);
        $this->actingAs($actor);

        $this->deleteJson('/clientes/'.$conFactura->id)->assertUnprocessable();
        $this->deleteJson('/api/clients/'.$conFactura->id)->assertUnprocessable();
        $this->deleteJson('/clientes/'.$conCita->id)->assertUnprocessable();
        $this->deleteJson('/api/clients/'.$conCita->id)->assertUnprocessable();

        $this->assertNotNull(Cliente::find($conFactura->id));
        $this->assertNotNull(Cliente::find($conCita->id));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinBorrado')]
    public function test_recepcion_estilista_y_contador_no_borran_clientes(string $role): void
    {
        $web = $this->cliente();
        $api = $this->cliente();
        $this->actingAs($this->usuario($role));

        $this->deleteJson('/clientes/'.$web->id)->assertForbidden();
        $this->deleteJson('/api/clients/'.$api->id)->assertForbidden();

        $this->assertNotNull(Cliente::find($web->id));
        $this->assertNotNull(Cliente::find($api->id));
    }

    /** @return array<string, array{string}> */
    public static function rolesSinBorrado(): array
    {
        return ['recepcion' => ['recepcion'], 'estilista' => ['estilista'], 'contador' => ['contador']];
    }

    // --------------------------------------------------------------------- menu

    /** @return array<string, array{string, string, bool}> rol, pagina que ese rol puede ver sin datos, ve el enlace */
    public static function menuPorRol(): array
    {
        return [
            'alvaro' => ['alvaro', '/historial-ventas', true],
            'admin' => ['admin', '/historial-ventas', true],
            'recepcion' => ['recepcion', '/historial-ventas', true],
            'contador' => ['contador', '/historial-ventas', false],
            'estilista' => ['estilista', '/agenda', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('menuPorRol')]
    public function test_el_menu_muestra_clientes_solo_a_quien_tiene_el_modulo(string $role, string $pagina, bool $ve): void
    {
        $this->actingAs($this->usuario($role));

        $respuesta = $this->get($pagina)->assertOk();
        $enlace = 'href="'.url('/clientes').'"';
        $ve ? $respuesta->assertSee($enlace, false) : $respuesta->assertDontSee($enlace, false);
    }

    public function test_recepcion_no_ve_borrar_ni_controles_de_grupo_y_credito_en_la_vista(): void
    {
        $cliente = $this->cliente();
        $this->actingAs($this->usuario('recepcion'));

        $this->get('/clientes')->assertOk()
            ->assertSee('Nuevo Cliente')
            ->assertSee('editClient(', false)
            ->assertDontSee('deleteClient('.$cliente->id.')', false)
            ->assertDontSee('x-model="form.customer_group_id"', false)
            ->assertDontSee('x-model.number="form.credit_limit"', false)
            ->assertDontSee('x-model.number="form.credit_days"', false)
            ->assertDontSee('Nuevo grupo');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueBorran')]
    public function test_admin_y_alvaro_ven_borrar_y_controles_de_grupo_y_credito_en_la_vista(string $role): void
    {
        $cliente = $this->cliente();
        $this->actingAs($this->usuario($role));

        $this->get('/clientes')->assertOk()
            ->assertSee('deleteClient('.$cliente->id.')', false)
            ->assertSee('x-model="form.customer_group_id"', false)
            ->assertSee('x-model.number="form.credit_limit"', false)
            ->assertSee('x-model.number="form.credit_days"', false)
            ->assertSee('Nuevo grupo');
    }
}
