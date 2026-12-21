<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\Empleado;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fase D: alta, cambio y baja de usuarios (EmpleadoController) quedan en la bitacora. Un cambio de rol, correo,
 * sueldo, comisiones, contrasena o PIN exige motivo; la baja tambien. Nunca se guarda el PIN ni la contrasena
 * (ni en claro ni como hash): solo que cambiaron.
 */
class UsuarioBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private Usuario $admin;

    private Usuario $estilista;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuario('admin', 'admin@d6.test');
        $this->estilista = $this->usuario('estilista', 'estilista@d6.test');
        $this->actingAs($this->admin);
    }

    private function usuario(string $role, string $email): Usuario
    {
        $u = Usuario::create([
            'name' => 'U '.$role, 'email' => $email, 'password' => 'clave-original-1',
            'pin_seguridad' => Hash::make('7391'), 'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D6 '.$role])->id, 'is_active' => true,
        ]);
        Empleado::crearParaUsuario($u);

        return $u;
    }

    private function cuerpo(Usuario $u, array $cambios = []): array
    {
        return array_merge([
            'name' => $u->name, 'email' => $u->email, 'role' => $u->role,
            'salario_fijo' => 0, 'fecha_ingreso' => now()->toDateString(),
        ], $cambios);
    }

    public function test_el_alta_queda_en_la_bitacora_sin_contrasena_ni_pin(): void
    {
        $this->postJson('/empleados', [
            'name' => 'Nueva D6', 'email' => 'nueva@d6.test', 'password' => 'clave-secreta-999', 'role' => 'recepcion',
            'pin_seguridad' => '2468',
        ])->assertOk();

        $u = Usuario::where('email', 'nueva@d6.test')->sole();
        $fila = BitacoraAccion::where('accion', 'usuario.crear')->where('documento_id', $u->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertNull($fila->antes);
        $this->assertSame('recepcion', $fila->despues['role']);
        $this->assertTrue($fila->despues['pin_asignado']);
        $this->assertNoHaySecretos($fila);
    }

    public function test_un_cambio_de_rol_sin_motivo_se_rechaza_y_no_cambia_nada(): void
    {
        foreach ([[], ['motivo' => ''], ['motivo' => '  '], ['motivo' => 'abc']] as $extra) {
            $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, ['role' => 'recepcion'] + $extra))
                ->assertStatus(422)->assertJsonValidationErrors('motivo');
        }

        $this->assertSame('estilista', $this->estilista->fresh()->role);
        $this->assertSame(0, BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $this->estilista->id)->count());
    }

    public function test_cambiar_rol_contrasena_y_pin_con_motivo_queda_registrado_sin_secretos(): void
    {
        $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, [
            'role' => 'recepcion', 'password' => 'otra-clave-secreta-1', 'pin_seguridad' => '8642',
            'motivo' => 'Pasa a recepción y renueva credenciales',
        ]))->assertOk();

        $e = $this->estilista->fresh();
        $this->assertSame('recepcion', $e->role);
        $this->assertTrue(Hash::check('8642', $e->pin_seguridad));

        $fila = BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $this->estilista->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertSame('Pasa a recepción y renueva credenciales', $fila->motivo);
        $this->assertSame('estilista', $fila->antes['role']);
        $this->assertSame('recepcion', $fila->despues['role']);
        $this->assertTrue($fila->despues['password_cambiada']);
        $this->assertTrue($fila->despues['pin_cambiado']);
        $this->assertNoHaySecretos($fila);
    }

    public function test_solo_cambiar_el_pin_tambien_exige_motivo(): void
    {
        $hash = $this->estilista->pin_seguridad;

        $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, ['pin_seguridad' => '1357']))
            ->assertStatus(422)->assertJsonValidationErrors('motivo');

        $this->assertSame($hash, $this->estilista->fresh()->pin_seguridad);
    }

    public function test_un_cambio_de_sueldo_o_comision_exige_motivo_y_guarda_antes_y_despues(): void
    {
        $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, ['salario_fijo' => 4500]))
            ->assertStatus(422)->assertJsonValidationErrors('motivo');

        $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, ['salario_fijo' => 4500, 'motivo' => 'Aumento anual aprobado']))->assertOk();

        $fila = BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $this->estilista->id)->sole();
        $this->assertEquals(0, $fila->antes['salario_fijo']);
        $this->assertEquals(4500, $fila->despues['salario_fijo']);
    }

    public function test_cambiar_solo_el_nombre_no_exige_motivo_pero_queda_registrado(): void
    {
        $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, ['name' => 'Nombre corregido']))->assertOk();

        $fila = BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $this->estilista->id)->sole();
        $this->assertNull($fila->motivo);
        $this->assertSame('Nombre corregido', $fila->despues['name']);
    }

    public function test_guardar_sin_cambios_no_registra_nada(): void
    {
        $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista))->assertOk();

        $this->assertSame(0, BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $this->estilista->id)->count());
    }

    public function test_la_baja_sin_motivo_no_desactiva_al_usuario(): void
    {
        foreach ([[], ['motivo' => ''], ['motivo' => 'abc']] as $cuerpo) {
            $this->deleteJson('/empleados/'.$this->estilista->id, $cuerpo)->assertStatus(422)->assertJsonValidationErrors('motivo');
        }

        $this->assertTrue((bool) $this->estilista->fresh()->is_active);
        $this->assertSame(0, BitacoraAccion::where('accion', 'usuario.baja')->count());
    }

    public function test_la_baja_con_motivo_desactiva_y_queda_en_la_bitacora(): void
    {
        $this->deleteJson('/empleados/'.$this->estilista->id, ['motivo' => 'Terminó su contrato'])->assertOk();

        $this->assertFalse((bool) $this->estilista->fresh()->is_active);
        $fila = BitacoraAccion::where('accion', 'usuario.baja')->where('documento_id', $this->estilista->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertSame('Terminó su contrato', $fila->motivo);
        $this->assertTrue($fila->antes['is_active']);
        $this->assertFalse($fila->despues['is_active']);

        // Repetir la baja no duplica el rastro.
        $this->deleteJson('/empleados/'.$this->estilista->id, ['motivo' => 'Segunda baja repetida'])->assertOk();
        $this->assertSame(1, BitacoraAccion::where('accion', 'usuario.baja')->where('documento_id', $this->estilista->id)->count());
    }

    public function test_si_la_bitacora_falla_el_cambio_se_revierte(): void
    {
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, ['role' => 'contador', 'motivo' => 'Cambio que debe revertirse']))->assertStatus(500);
        $this->assertSame('estilista', $this->estilista->fresh()->role);

        $this->deleteJson('/empleados/'.$this->estilista->id, ['motivo' => 'Baja que debe revertirse'])->assertStatus(500);
        $this->assertTrue((bool) $this->estilista->fresh()->is_active);
    }

    /** Ni la contraseña ni el PIN aparecen en la fila, en claro o como hash. */
    private function assertNoHaySecretos(BitacoraAccion $fila): void
    {
        $crudo = (string) DB::table('bitacora_acciones')->where('id', $fila->id)->value('antes')
            .(string) DB::table('bitacora_acciones')->where('id', $fila->id)->value('despues');
        foreach (['clave-secreta-999', 'otra-clave-secreta-1', '2468', '8642', '7391', '$2y$'] as $secreto) {
            $this->assertStringNotContainsString($secreto, $crudo, "La bitácora contiene «{$secreto}».");
        }
    }
}
