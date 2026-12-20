<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * S4 (SEG-04): quién puede marcar la asistencia de quién.
 *  - alvaro, admin y recepcion marcan a cualquier empleado ACTIVO.
 *  - cualquier otro rol con acceso (estilista) solo la propia: el user_id del
 *    formulario se ignora y se toma el del usuario autenticado. El contador no
 *    tiene asistencia (D4: 403).
 *  - el destino debe existir y estar activo; se registra quién marcó.
 */
class AsistenciaPropiaTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role, string $email, bool $activo = true): Usuario
    {
        return Usuario::create([
            'name' => 'U '.$email,
            'email' => $email,
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'S4 '.$role])->id,
            'is_active' => $activo,
        ]);
    }

    private function marcar(Usuario $actor, $userId): \Illuminate\Testing\TestResponse
    {
        $cuerpo = ['time_in' => '09:00'];
        if ($userId !== null) {
            $cuerpo['user_id'] = $userId;
        }

        return $this->actingAs($actor)->postJson('/asistencia', $cuerpo);
    }

    private function marcas(Usuario $u): int
    {
        return Asistencia::where('user_id', $u->id)->whereDate('date', today())->count();
    }

    /** @return array<string, array{string}> */
    public static function rolesSoloPropios(): array
    {
        // D4 (A5): el contador ya no tiene /asistencia (403, ver Permisos/ContadorSoloLecturaTest);
        // el estilista es el rol que marca solo la propia.
        return ['estilista' => ['estilista']];
    }

    /** @return array<string, array{string}> */
    public static function rolesQueMarcanAOtros(): array
    {
        return ['recepcion' => ['recepcion'], 'admin' => ['admin'], 'alvaro' => ['alvaro']];
    }

    // ---------------- el atacante NO logra marcar a otro ----------------

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSoloPropios')]
    public function test_un_rol_sin_permiso_no_marca_a_otro_y_se_registra_a_si_mismo(string $role): void
    {
        $actor = $this->usuario($role, $role.'@s4.test');
        $victima = $this->usuario('estilista', 'victima@s4.test');

        $this->marcar($actor, $victima->id)->assertOk();

        $this->assertSame(0, $this->marcas($victima), 'No debe crearse ni sobrescribirse la asistencia ajena.');
        $propia = Asistencia::where('user_id', $actor->id)->whereDate('date', today())->first();
        $this->assertNotNull($propia, 'La marca se aplica al usuario autenticado.');
        $this->assertSame($actor->id, (int) $propia->registrado_por);
    }

    public function test_un_rol_sin_permiso_no_sobrescribe_la_entrada_ajena_existente(): void
    {
        $actor = $this->usuario('estilista', 'estilista@s4.test');
        $victima = $this->usuario('estilista', 'victima@s4.test');
        Asistencia::create(['user_id' => $victima->id, 'date' => today()->toDateString(), 'time_in' => '08:00']);

        $this->marcar($actor, $victima->id)->assertOk();

        $this->assertSame('08:00:00', Asistencia::where('user_id', $victima->id)->whereDate('date', today())->value('time_in'));
    }

    public function test_el_rol_sin_permiso_puede_marcar_la_propia_sin_enviar_user_id(): void
    {
        $actor = $this->usuario('estilista', 'estilista@s4.test');

        $this->marcar($actor, null)->assertOk();

        $this->assertSame(1, $this->marcas($actor));
    }

    // ---------------- lo legítimo se conserva ----------------

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueMarcanAOtros')]
    public function test_recepcion_admin_y_alvaro_marcan_a_un_empleado_activo(string $role): void
    {
        $actor = $this->usuario($role, $role.'@s4.test');
        $empleado = $this->usuario('estilista', 'empleado@s4.test');

        $this->marcar($actor, $empleado->id)->assertOk();

        $marca = Asistencia::where('user_id', $empleado->id)->whereDate('date', today())->first();
        $this->assertNotNull($marca);
        $this->assertSame($actor->id, (int) $marca->registrado_por, 'Debe registrarse quién marcó.');
        $this->assertSame(0, $this->marcas($actor), 'No se crea marca para quien registra.');
    }

    // ---------------- el destino debe existir y estar activo ----------------

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueMarcanAOtros')]
    public function test_no_se_marca_a_un_usuario_inactivo(string $role): void
    {
        $actor = $this->usuario($role, $role.'@s4.test');
        $baja = $this->usuario('estilista', 'baja@s4.test', false);

        $this->marcar($actor, $baja->id)->assertStatus(422);

        $this->assertSame(0, $this->marcas($baja));
    }

    public function test_no_se_marca_a_un_usuario_inexistente(): void
    {
        $actor = $this->usuario('recepcion', 'recepcion@s4.test');
        $antes = Asistencia::count();

        $this->marcar($actor, 99999999)->assertStatus(422);

        $this->assertSame($antes, Asistencia::count());
    }
}
