<?php

namespace Tests\Feature\Permisos;

use App\Models\Asistencia;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A8 (SEG-06): POST /asistencia/salida tiene ruta y aplica la regla de actor de S4.
 *
 *  - Sin sesion: redirige a /login. El contador no tiene asistencia (D4): 403 y nada cambia.
 *  - alvaro, admin y recepcion registran la salida de OTRO colaborador activo; el destino debe existir
 *    y estar activo (422 si no) y debe tener entrada hoy (422 si no).
 *  - estilista: el user_id enviado se IGNORA y se registra la salida de la propia asistencia.
 *  - time_out obligatorio con formato H:i; una segunda salida el mismo dia actualiza y recalcula.
 *
 * Fixtures propios, sin depender de datos sembrados.
 */
class AsistenciaSalidaPorRolTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['salon.nomina.jornada_horas_diarias' => 8]);
    }

    private function usuario(string $role, bool $activo = true): Usuario
    {
        return Usuario::create([
            'name' => 'A8 '.$role,
            'email' => uniqid('a8'.$role).'@a8.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A8 '.$role])->id,
            'is_active' => $activo,
        ]);
    }

    private function entrada(Usuario $u, string $hora = '08:00'): Asistencia
    {
        return Asistencia::create(['user_id' => $u->id, 'date' => today()->toDateString(), 'time_in' => $hora]);
    }

    private function salida(?Usuario $actor, array $cuerpo): TestResponse
    {
        $peticion = $actor ? $this->actingAs($actor) : $this;

        return $peticion->postJson('/asistencia/salida', $cuerpo);
    }

    private function fila(Usuario $u): ?Asistencia
    {
        return Asistencia::where('user_id', $u->id)->whereDate('date', today())->first();
    }

    /** @return array<string, array{string}> */
    public static function rolesQueMarcanAOtros(): array
    {
        return ['recepcion' => ['recepcion'], 'admin' => ['admin'], 'alvaro' => ['alvaro']];
    }

    // ---------------- sin sesion y contador ----------------

    public function test_sin_sesion_redirige_al_login(): void
    {
        $this->post('/asistencia/salida', ['user_id' => 1, 'time_out' => '17:00'])->assertRedirect('/login');
    }

    public function test_el_contador_recibe_403_y_no_cambia_nada(): void
    {
        $contador = $this->usuario('contador');
        $colaborador = $this->usuario('estilista');
        $this->entrada($colaborador);

        $this->salida($contador, ['user_id' => $colaborador->id, 'time_out' => '17:00'])->assertStatus(403);

        $this->assertNull($this->fila($colaborador)->time_out);
        $this->assertNull($this->fila($colaborador)->horas_trabajadas);
        $this->assertNull($this->fila($contador));
    }

    // ---------------- alvaro, admin y recepcion marcan a otros ----------------

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueMarcanAOtros')]
    public function test_registra_la_salida_de_otro_colaborador_y_calcula_horas(string $role): void
    {
        $actor = $this->usuario($role);
        $colaborador = $this->usuario('estilista');
        $this->entrada($colaborador, '08:00');

        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => '18:30'])
            ->assertOk()
            ->assertJson(['horas_trabajadas' => 10.5, 'horas_extras' => 2.5]);

        $fila = $this->fila($colaborador);
        $this->assertSame('18:30:00', $fila->time_out);
        $this->assertEqualsWithDelta(10.5, (float) $fila->horas_trabajadas, 0.001);
        $this->assertEqualsWithDelta(2.5, (float) $fila->horas_extras, 0.001);
        $this->assertNull($this->fila($actor), 'No se crea asistencia para quien registra.');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueMarcanAOtros')]
    public function test_jornada_exacta_no_genera_horas_extra(string $role): void
    {
        $actor = $this->usuario($role);
        $colaborador = $this->usuario('estilista');
        $this->entrada($colaborador, '09:00');

        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => '17:00'])->assertOk();

        $fila = $this->fila($colaborador);
        $this->assertEqualsWithDelta(8.0, (float) $fila->horas_trabajadas, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $fila->horas_extras, 0.001);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueMarcanAOtros')]
    public function test_destino_inactivo_es_422_y_no_cambia(string $role): void
    {
        $actor = $this->usuario($role);
        $baja = $this->usuario('estilista', false);
        $this->entrada($baja);

        $this->salida($actor, ['user_id' => $baja->id, 'time_out' => '17:00'])->assertStatus(422);

        $this->assertNull($this->fila($baja)->time_out);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueMarcanAOtros')]
    public function test_destino_inexistente_o_ausente_es_422(string $role): void
    {
        $actor = $this->usuario($role);
        $antes = Asistencia::count();

        $this->salida($actor, ['user_id' => 99999999, 'time_out' => '17:00'])->assertStatus(422);
        $this->salida($actor, ['time_out' => '17:00'])->assertStatus(422);

        $this->assertSame($antes, Asistencia::count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesQueMarcanAOtros')]
    public function test_sin_entrada_hoy_es_422(string $role): void
    {
        $actor = $this->usuario($role);
        $colaborador = $this->usuario('estilista');

        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => '17:00'])->assertStatus(422);

        $this->assertNull($this->fila($colaborador), 'No se crea una fila solo con salida.');
    }

    // ---------------- estilista: solo la propia ----------------

    public function test_estilista_ignora_el_user_id_ajeno_y_registra_su_propia_salida(): void
    {
        $estilista = $this->usuario('estilista');
        $otro = $this->usuario('estilista');
        $this->entrada($estilista, '08:00');
        $this->entrada($otro, '08:00');

        $this->salida($estilista, ['user_id' => $otro->id, 'time_out' => '17:00'])->assertOk();

        $this->assertSame('17:00:00', $this->fila($estilista)->time_out);
        $this->assertEqualsWithDelta(9.0, (float) $this->fila($estilista)->horas_trabajadas, 0.001);
        $this->assertNull($this->fila($otro)->time_out, 'La asistencia ajena no cambia.');
        $this->assertNull($this->fila($otro)->horas_trabajadas);
    }

    public function test_estilista_sin_user_id_registra_su_propia_salida(): void
    {
        $estilista = $this->usuario('estilista');
        $this->entrada($estilista, '08:00');

        $this->salida($estilista, ['time_out' => '16:00'])->assertOk();

        $this->assertSame('16:00:00', $this->fila($estilista)->time_out);
    }

    public function test_estilista_sin_entrada_propia_es_422_aunque_el_otro_tenga_entrada(): void
    {
        $estilista = $this->usuario('estilista');
        $otro = $this->usuario('estilista');
        $this->entrada($otro);

        $this->salida($estilista, ['user_id' => $otro->id, 'time_out' => '17:00'])->assertStatus(422);

        $this->assertNull($this->fila($otro)->time_out);
        $this->assertNull($this->fila($estilista));
    }

    // ---------------- validacion ----------------

    /** @return array<string, array{array<string, string>}> */
    public static function timeOutInvalidos(): array
    {
        return [
            'ausente' => [[]],
            'texto' => [['time_out' => 'tarde']],
            'hora_imposible' => [['time_out' => '25:99']],
            'con_segundos' => [['time_out' => '17:00:00']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('timeOutInvalidos')]
    public function test_time_out_ausente_o_mal_formado_es_422(array $extra): void
    {
        $actor = $this->usuario('recepcion');
        $colaborador = $this->usuario('estilista');
        $this->entrada($colaborador);

        $this->salida($actor, ['user_id' => $colaborador->id] + $extra)
            ->assertStatus(422)
            ->assertJsonValidationErrors('time_out');

        $this->assertNull($this->fila($colaborador)->time_out);
    }

    // ---------------- idempotencia y borde ----------------

    public function test_una_segunda_salida_actualiza_y_recalcula_sin_duplicar_filas(): void
    {
        $actor = $this->usuario('recepcion');
        $colaborador = $this->usuario('estilista');
        $this->entrada($colaborador, '08:00');

        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => '17:00'])->assertOk();
        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => '19:00'])->assertOk();

        $this->assertSame(1, Asistencia::where('user_id', $colaborador->id)->whereDate('date', today())->count());
        $fila = $this->fila($colaborador);
        $this->assertSame('19:00:00', $fila->time_out);
        $this->assertEqualsWithDelta(11.0, (float) $fila->horas_trabajadas, 0.001);
        $this->assertEqualsWithDelta(3.0, (float) $fila->horas_extras, 0.001);
    }

    /** @return array<string, array{string}> */
    public static function salidasNoPosteriores(): array
    {
        return ['antes_de_la_entrada' => ['07:00'], 'igual_a_la_entrada' => ['08:00']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('salidasNoPosteriores')]
    public function test_salida_no_posterior_a_la_entrada_es_422_y_no_cambia_nada(string $salida): void
    {
        $actor = $this->usuario('recepcion');
        $colaborador = $this->usuario('estilista');
        $this->entrada($colaborador, '08:00');

        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => $salida])
            ->assertStatus(422)
            ->assertJsonValidationErrors('time_out');

        $fila = $this->fila($colaborador);
        $this->assertNull($fila->time_out);
        // La columna trae 0.00 por defecto: lo que importa es que no queda ningun calculo ni valor negativo.
        $this->assertEqualsWithDelta(0.0, (float) $fila->horas_trabajadas, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $fila->horas_extras, 0.001);
    }

    public function test_una_salida_invalida_no_borra_una_salida_valida_ya_registrada(): void
    {
        $actor = $this->usuario('recepcion');
        $colaborador = $this->usuario('estilista');
        $this->entrada($colaborador, '08:00');
        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => '17:00'])->assertOk();

        $this->salida($actor, ['user_id' => $colaborador->id, 'time_out' => '06:00'])->assertStatus(422);

        $fila = $this->fila($colaborador);
        $this->assertSame('17:00:00', $fila->time_out);
        $this->assertEqualsWithDelta(9.0, (float) $fila->horas_trabajadas, 0.001);
    }
}
