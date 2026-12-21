<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * S2 (SEG-01): un administrador no puede escalar a propietario. No crea,
 * edita, desactiva ni cambia el rol de usuarios 'alvaro', ni asigna ese rol.
 * Lo legítimo se conserva: admin gestiona al resto y el propietario gestiona todo.
 */
class EmpleadoEscaladaRolTest extends TestCase
{
    use DatabaseTransactions;

    private Usuario $admin;
    private Usuario $alvaro;
    private Usuario $estilista;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuario('admin', 'admin@s2.test');
        $this->alvaro = $this->usuario('alvaro', 'alvaro@s2.test', '4826');
        $this->estilista = $this->usuario('estilista', 'estilista@s2.test');
    }

    private function usuario(string $role, string $email, ?string $pin = null): Usuario
    {
        $u = Usuario::create([
            'name' => 'U '.$role,
            'email' => $email,
            'password' => 'clave-original-1',
            'pin_seguridad' => $pin ? Hash::make($pin) : null,
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'S2 '.$role])->id,
            'is_active' => true,
        ]);
        Empleado::crearParaUsuario($u); // expediente RRHH, como lo crea EmpleadoController::store

        return $u;
    }

    private function cuerpo(Usuario $u, array $cambios = []): array
    {
        // El formulario real siempre envía salario e ingreso (el expediente RRHH los exige).
        return array_merge([
            'name' => $u->name, 'email' => $u->email, 'role' => $u->role,
            'salario_fijo' => 0, 'fecha_ingreso' => now()->toDateString(),
        ], $cambios);
    }

    // ---------------- el atacante (admin) NO logra lo que antes lograba ----------------

    public function test_admin_no_puede_crear_un_usuario_alvaro(): void
    {
        $this->actingAs($this->admin)->postJson('/empleados', [
            'name' => 'Falso Propietario', 'email' => 'falso@s2.test', 'password' => 'clave-nueva-123',
            'role' => 'alvaro', 'pin_seguridad' => '1111',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'falso@s2.test']);
    }

    public function test_admin_no_puede_resetear_clave_ni_pin_del_propietario(): void
    {
        $hashClave = $this->alvaro->password;
        $hashPin = $this->alvaro->pin_seguridad;

        $this->actingAs($this->admin)->putJson('/empleados/'.$this->alvaro->id, $this->cuerpo($this->alvaro, [
            'password' => 'toma-el-control-1', 'pin_seguridad' => '9999',
        ]))->assertForbidden();

        $this->alvaro->refresh();
        $this->assertSame($hashClave, $this->alvaro->password);
        $this->assertSame($hashPin, $this->alvaro->pin_seguridad);
        $this->assertTrue(Hash::check('4826', $this->alvaro->pin_seguridad));
    }

    public function test_admin_no_puede_cambiar_rol_ni_datos_del_propietario(): void
    {
        $this->actingAs($this->admin)->putJson('/empleados/'.$this->alvaro->id, $this->cuerpo($this->alvaro, [
            'role' => 'recepcion', 'name' => 'Renombrado', 'email' => 'otro@s2.test',
        ]))->assertForbidden();

        $this->alvaro->refresh();
        $this->assertSame('alvaro', $this->alvaro->role);
        $this->assertSame('alvaro@s2.test', $this->alvaro->email);
    }

    public function test_admin_no_puede_desactivar_al_propietario(): void
    {
        $this->actingAs($this->admin)->deleteJson('/empleados/'.$this->alvaro->id)->assertForbidden();

        $this->assertTrue((bool) $this->alvaro->fresh()->is_active);
    }

    public function test_admin_no_puede_asignar_el_rol_alvaro_a_otro_usuario(): void
    {
        $this->actingAs($this->admin)->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, [
            'role' => 'alvaro',
        ]))->assertForbidden();

        $this->assertSame('estilista', $this->estilista->fresh()->role);
    }

    public function test_update_ignora_campos_no_declarados_como_is_active(): void
    {
        $this->actingAs($this->admin)->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, [
            'name' => 'Nombre Nuevo', 'is_active' => false,
        ]))->assertOk();

        $e = $this->estilista->fresh();
        $this->assertSame('Nombre Nuevo', $e->name);
        $this->assertTrue((bool) $e->is_active, 'is_active solo cambia por destroy(), no por update().');
    }

    // ---------------- lo legítimo se conserva ----------------

    public function test_admin_sigue_gestionando_a_los_demas_roles(): void
    {
        $this->actingAs($this->admin)->postJson('/empleados', [
            'name' => 'Nueva Recepción', 'email' => 'recep@s2.test', 'password' => 'clave-nueva-123', 'role' => 'recepcion',
        ])->assertOk();
        $this->assertDatabaseHas('users', ['email' => 'recep@s2.test', 'role' => 'recepcion']);

        $this->actingAs($this->admin)->putJson('/empleados/'.$this->estilista->id, $this->cuerpo($this->estilista, [
            'role' => 'contador', 'password' => 'otra-clave-1234', 'motivo' => 'Cambio de funciones del colaborador',
        ]))->assertOk();
        $e = $this->estilista->fresh();
        $this->assertSame('contador', $e->role);
        $this->assertTrue(Hash::check('otra-clave-1234', $e->password));

        $this->actingAs($this->admin)->deleteJson('/empleados/'.$this->estilista->id, ['motivo' => 'Fin de la relación laboral'])->assertOk();
        $this->assertFalse((bool) $this->estilista->fresh()->is_active);
    }

    public function test_el_propietario_sigue_gestionando_usuarios_alvaro(): void
    {
        $this->actingAs($this->alvaro)->postJson('/empleados', [
            'name' => 'Segundo Propietario', 'email' => 'alvaro2@s2.test', 'password' => 'clave-nueva-123', 'role' => 'alvaro',
        ])->assertOk();
        $this->assertDatabaseHas('users', ['email' => 'alvaro2@s2.test', 'role' => 'alvaro']);

        $this->actingAs($this->alvaro)->putJson('/empleados/'.$this->alvaro->id, $this->cuerpo($this->alvaro, [
            'name' => 'Propietario Editado', 'pin_seguridad' => '5555', 'motivo' => 'Renovación del PIN del propietario',
        ]))->assertOk();
        $a = $this->alvaro->fresh();
        $this->assertSame('Propietario Editado', $a->name);
        $this->assertTrue(Hash::check('5555', $a->pin_seguridad));
    }
}
