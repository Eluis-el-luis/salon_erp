<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * D2 (A3): la agenda se LEE con alvaro, admin, recepcion y estilista (el estilista
 * ve todas las citas); se ESCRIBE (crear, cambiar estado, editar detalles, borrar)
 * solo con alvaro, admin y recepcion; el contador no tiene acceso a la agenda ni a
 * la API de citas. Fixtures propios, sin depender de datos sembrados.
 *
 * D11 (A10): las citas no se borran; se cancelan y reactivan por estado. No existe la ruta
 * DELETE /api/appointments/{id} (405 para todos los roles). La bitacora de los cambios de estado
 * es el bloque D (D9).
 */
class AgendaPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private const DIA = '2026-12-01';

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'A3 '.$role,
            'email' => uniqid('a3'.$role).'@a3.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A3 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /** Cita pendiente a las $hora asignada a $estilista; devuelve la cita. */
    private function cita(Usuario $estilista, string $hora = '10:00:00'): Cita
    {
        $cliente = Cliente::create(['name' => 'Cliente A3 '.uniqid()]);
        $servicio = Servicio::create(['name' => 'Servicio A3 '.uniqid(), 'price' => 100, 'duration' => 45, 'is_active' => true]);
        $cita = Cita::create([
            'client_id' => $cliente->id, 'service_id' => $servicio->id,
            'appointment_date' => self::DIA.' '.$hora, 'duration_minutes' => 45, 'status' => 'pendiente',
        ]);
        $cita->estilistas()->sync([$estilista->id]);

        return $cita;
    }

    /** @return array<string, array{string}> */
    public static function rolesDeLectura(): array
    {
        return ['alvaro' => ['alvaro'], 'admin' => ['admin'], 'recepcion' => ['recepcion'], 'estilista' => ['estilista']];
    }

    /** @return array<string, array{string}> */
    public static function rolesDeEscritura(): array
    {
        return ['alvaro' => ['alvaro'], 'admin' => ['admin'], 'recepcion' => ['recepcion']];
    }

    /** @return array<string, array{string}> */
    public static function rolesSinEscritura(): array
    {
        return ['estilista' => ['estilista'], 'contador' => ['contador']];
    }

    // ------------------------------------------------------------------ lectura

    #[DataProvider('rolesDeLectura')]
    public function test_alvaro_admin_recepcion_y_estilista_leen_la_agenda(string $role): void
    {
        $cita = $this->cita($this->usuario('estilista'));
        $this->actingAs($this->usuario($role));

        $this->get('/agenda?fecha='.self::DIA)->assertOk();
        $this->getJson('/api/appointments?fecha='.self::DIA)->assertOk()->assertJsonFragment(['id' => $cita->id]);
        $this->getJson('/api/appointments/'.$cita->id)->assertOk();
    }

    public function test_el_contador_no_tiene_acceso_a_la_agenda(): void
    {
        $cita = $this->cita($this->usuario('estilista'));
        $this->actingAs($this->usuario('contador'));

        $this->get('/agenda?fecha='.self::DIA)->assertForbidden();
        $this->getJson('/api/appointments?fecha='.self::DIA)->assertForbidden();
        $this->getJson('/api/appointments/'.$cita->id)->assertForbidden();
    }

    public function test_sin_sesion_la_agenda_redirige_y_la_api_responde_401(): void
    {
        $cita = $this->cita($this->usuario('estilista'));

        $this->get('/agenda')->assertRedirect('/login');
        $this->getJson('/api/appointments')->assertUnauthorized();
        $this->getJson('/api/appointments/'.$cita->id)->assertUnauthorized();
    }

    public function test_el_estilista_ve_las_citas_de_otros_estilistas(): void
    {
        $otro = $this->usuario('estilista');
        $citaAjena = $this->cita($otro);
        $this->actingAs($this->usuario('estilista'));

        $this->getJson('/api/appointments?fecha='.self::DIA)->assertOk()
            ->assertJsonFragment(['id' => $citaAjena->id]);
        $this->get('/agenda?fecha='.self::DIA)->assertOk()
            ->assertViewHas('citas', fn ($citas) => $citas->pluck('id')->contains($citaAjena->id));
    }

    // ---------------------------------------------------------------- escritura

    #[DataProvider('rolesDeEscritura')]
    public function test_alvaro_admin_y_recepcion_crean_cambian_estado_y_editan_citas(string $role): void
    {
        $estilista = $this->usuario('estilista');
        $cita = $this->cita($estilista, '10:00:00');
        $this->actingAs($this->usuario($role));
        $antes = Cita::count();

        // Crear (otro horario del mismo estilista).
        $this->postJson('/api/appointments', [
            'client_id' => $cita->client_id, 'service_id' => $cita->service_id,
            'stylists' => [$estilista->id], 'appointment_date' => self::DIA.'T15:00',
        ])->assertCreated();
        $this->assertSame($antes + 1, Cita::count());

        // Cambiar estado.
        $this->putJson('/api/appointments/'.$cita->id, ['status' => 'completada'])->assertOk();
        $this->assertSame('completada', $cita->fresh()->status);

        // Editar detalles (con la huella de versión que entrega la lectura).
        $token = $this->getJson('/api/appointments/'.$cita->id)->assertOk()->json('edit_token');
        $this->putJson('/api/appointments/'.$cita->id.'/details', ['edit_token' => $token, 'notes' => 'Nota A3'])->assertOk();
        $this->assertSame('Nota A3', $cita->fresh()->notes);
    }

    /** D11: las citas se desactivan y reactivan por estado; no se borran. */
    #[DataProvider('rolesDeEscritura')]
    public function test_alvaro_admin_y_recepcion_cancelan_y_reactivan_una_cita_sin_borrarla(string $role): void
    {
        $cita = $this->cita($this->usuario('estilista'));
        $this->actingAs($this->usuario($role));

        foreach (['cancelada', 'pendiente', 'no_asistio', 'pendiente'] as $estado) {
            $this->putJson('/api/appointments/'.$cita->id, ['status' => $estado])->assertOk();
            $this->assertSame($estado, $cita->fresh()->status);
        }
        $this->assertNotNull(Cita::find($cita->id), 'La cita sigue existiendo.');
    }

    /** D3/D9: cada cambio de estado de una cita queda en la bitacora con estado antes/despues y quien lo hizo. */
    public function test_cada_cambio_de_estado_de_una_cita_queda_en_la_bitacora(): void
    {
        $cita = $this->cita($this->usuario('estilista'));
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        foreach (['cancelada', 'pendiente'] as $estado) {
            $this->putJson('/api/appointments/'.$cita->id, ['status' => $estado])->assertOk();
        }
        // Mismo estado otra vez: no es un cambio, no genera fila.
        $this->putJson('/api/appointments/'.$cita->id, ['status' => 'pendiente'])->assertOk();

        $filas = BitacoraAccion::where('accion', 'cita.estado')->where('documento_id', $cita->id)->orderBy('id')->get();
        $this->assertCount(2, $filas);
        $this->assertSame($recepcion->id, $filas[0]->usuario_id);
        $this->assertSame('pendiente', $filas[0]->antes['status']);
        $this->assertSame('cancelada', $filas[0]->despues['status']);
        $this->assertSame('cancelada', $filas[1]->antes['status']);
        $this->assertSame('pendiente', $filas[1]->despues['status']);
        $this->assertSame('operativo', $filas[0]->ambito);
    }

    /** D11: no existe DELETE /api/appointments/{id}: responde 405 (no un 200 vacio) para todos los roles. */
    #[DataProvider('todosLosRoles')]
    public function test_nadie_borra_una_cita_no_existe_la_ruta_delete(string $role): void
    {
        $cita = $this->cita($this->usuario('estilista'));
        $antes = Cita::count();
        $this->actingAs($this->usuario($role));

        $this->deleteJson('/api/appointments/'.$cita->id)->assertStatus(405);

        $this->assertSame($antes, Cita::count());
        $this->assertNotNull(Cita::find($cita->id));
    }

    /** @return array<string, array{string}> */
    public static function todosLosRoles(): array
    {
        return ['alvaro' => ['alvaro'], 'admin' => ['admin'], 'recepcion' => ['recepcion'], 'estilista' => ['estilista'], 'contador' => ['contador']];
    }

    #[DataProvider('rolesSinEscritura')]
    public function test_estilista_y_contador_no_escriben_y_la_cita_no_cambia(string $role): void
    {
        $estilista = $this->usuario('estilista');
        $cita = $this->cita($estilista, '10:00:00');
        $antes = Cita::count();
        $estadoAntes = $cita->fresh()->only(['status', 'notes', 'appointment_date']);
        $this->actingAs($this->usuario($role));

        $this->postJson('/api/appointments', [
            'client_id' => $cita->client_id, 'service_id' => $cita->service_id,
            'stylists' => [$estilista->id], 'appointment_date' => self::DIA.'T15:00',
        ])->assertForbidden();
        $this->putJson('/api/appointments/'.$cita->id, ['status' => 'completada'])->assertForbidden();
        $this->patchJson('/api/appointments/'.$cita->id, ['status' => 'cancelada'])->assertForbidden();
        $this->putJson('/api/appointments/'.$cita->id.'/details', [
            'edit_token' => str_repeat('a', 64), 'notes' => 'Intrusa',
        ])->assertForbidden();

        $this->assertSame($antes, Cita::count());
        $this->assertSame($estadoAntes, $cita->fresh()->only(['status', 'notes', 'appointment_date']));
    }

    // ------------------------------------------------------------------- vista

    public function test_la_vista_del_estilista_no_trae_controles_de_escritura(): void
    {
        $cita = $this->cita($this->usuario('estilista'));
        $this->actingAs($this->usuario('estilista'));

        $this->get('/agenda?fecha='.self::DIA)->assertOk()
            ->assertSee($cita->cliente->name)
            ->assertDontSee('Nueva Cita')
            ->assertDontSee('id="appointment-form"', false)
            ->assertDontSee("editAppointment({$cita->id})", false)
            ->assertDontSee("completeAppointment({$cita->id})", false)
            ->assertDontSee("changeAppointmentStatus({$cita->id}, 'cancelada')", false)
            ->assertDontSee("changeAppointmentStatus({$cita->id}, 'no_asistio')", false)
            ->assertDontSee('appointment_id='.$cita->id.'&', false);
    }

    #[DataProvider('rolesDeEscritura')]
    public function test_la_vista_de_alvaro_admin_y_recepcion_trae_los_controles(string $role): void
    {
        $cita = $this->cita($this->usuario('estilista'));
        $this->actingAs($this->usuario($role));

        $this->get('/agenda?fecha='.self::DIA)->assertOk()
            ->assertSee('Nueva Cita')
            ->assertSee('id="appointment-form"', false)
            ->assertSee("editAppointment({$cita->id})", false)
            ->assertSee("completeAppointment({$cita->id})", false)
            ->assertSee("changeAppointmentStatus({$cita->id}, 'cancelada')", false)
            ->assertSee('appointment_id='.$cita->id.'&', false);
    }
}
