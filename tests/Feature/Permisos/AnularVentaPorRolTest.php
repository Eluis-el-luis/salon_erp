<?php

namespace Tests\Feature\Permisos;

use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * D5 (A6): POST /ventas/{id}/anular solo para admin y recepcion (alvaro por bypass).
 * El contador y el estilista reciben 403 y la venta no cambia. Las reglas del controlador
 * (motivo obligatorio, PIN de supervisor en modo estricto) no cambian: el PIN que se teclea
 * es siempre el de un supervisor (alvaro), tambien cuando quien anula es alvaro.
 *
 * Fixtures propios, sin depender de datos sembrados:
 *  - venta 'pagada' por modelo, sin pagos ni asientos: sirve para comprobar la autorizacion
 *    (403, error de validacion del PIN) porque en ningun caso debe cambiar;
 *  - venta 'borrador' por modelo: no tiene efectos aplicados, asi que la anulacion exitosa con
 *    PIN valido no necesita inventario, caja ni asientos.
 * La anulacion con efectos economicos (inventario, pagos, asientos REV-*) la cubren
 * SaleCancellationEvidenceTest y HistoricalInventoryReturnTest, que anulan como alvaro.
 */
class AnularVentaPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN = '4826';

    private function usuario(string $role, ?string $pin = null): Usuario
    {
        return Usuario::create([
            'name' => 'A6 '.$role,
            'email' => uniqid('a6'.$role).'@a6.test',
            'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A6 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /** Alvaro sembrado en la prueba: es el supervisor cuyo PIN autoriza la anulacion. */
    private function supervisor(): Usuario
    {
        return $this->usuario('alvaro', self::PIN);
    }

    private function venta(string $status = Venta::ESTADO_PAGADA): Venta
    {
        return Venta::create([
            'cashier_id' => $this->usuario('recepcion')->id,
            'subtotal' => 100, 'discount' => 0, 'total' => 100, 'status' => $status,
        ]);
    }

    private function conPin(string $motivo = 'Prueba A6 de anulacion'): array
    {
        return ['motivo' => $motivo, 'pin_supervisor' => self::PIN];
    }

    /** @return array<string, array{string}> */
    public static function rolesConAcceso(): array
    {
        return ['alvaro' => ['alvaro'], 'admin' => ['admin'], 'recepcion' => ['recepcion']];
    }

    /** @return array<string, array{string}> */
    public static function rolesDeAdminYRecepcion(): array
    {
        return ['admin' => ['admin'], 'recepcion' => ['recepcion']];
    }

    /** @return array<string, array{string}> */
    public static function rolesSinAcceso(): array
    {
        return ['contador' => ['contador'], 'estilista' => ['estilista']];
    }

    // --------------------------------------------------------------- denegados

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinAcceso')]
    public function test_contador_y_estilista_reciben_403_y_la_venta_sigue_pagada(string $role): void
    {
        $this->supervisor();
        $venta = $this->venta();
        $this->actingAs($this->usuario($role));

        // Con motivo y PIN de supervisor validos: el 403 viene del middleware, no de la validacion.
        $this->post('/ventas/'.$venta->id.'/anular', $this->conPin())->assertForbidden();
        $this->postJson('/ventas/'.$venta->id.'/anular', $this->conPin())->assertForbidden();

        $despues = $venta->fresh();
        $this->assertSame(Venta::ESTADO_PAGADA, $despues->status);
        $this->assertNull($despues->motivo_anulacion);
        $this->assertNull($despues->anulada_at);
        $this->assertNull($despues->anulada_por);
    }

    public function test_el_contador_no_anula_ni_un_borrador_con_pin_valido(): void
    {
        $this->supervisor();
        $borrador = $this->venta(Venta::ESTADO_BORRADOR);
        $this->actingAs($this->usuario('contador'));

        $this->post('/ventas/'.$borrador->id.'/anular', $this->conPin())->assertForbidden();

        $this->assertSame(Venta::ESTADO_BORRADOR, $borrador->fresh()->status);
    }

    public function test_sin_sesion_redirige_al_login_y_la_venta_no_cambia(): void
    {
        $venta = $this->venta();

        $this->post('/ventas/'.$venta->id.'/anular', $this->conPin())->assertRedirect('/login');

        $this->assertSame(Venta::ESTADO_PAGADA, $venta->fresh()->status);
    }

    // ---------------------------------------------------------------- permitidos

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConAcceso')]
    public function test_admin_recepcion_y_alvaro_llegan_al_controlador_y_sin_pin_no_anulan(string $role): void
    {
        $venta = $this->venta();
        $this->actingAs($this->usuario($role));

        // Sin PIN: error de validacion de pin_supervisor (no 403): la regla del controlador sigue en pie.
        $this->post('/ventas/'.$venta->id.'/anular', ['motivo' => 'Prueba A6 sin PIN'])
            ->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(Venta::ESTADO_PAGADA, $venta->fresh()->status);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConAcceso')]
    public function test_el_motivo_sigue_siendo_obligatorio(string $role): void
    {
        $this->supervisor();
        $venta = $this->venta();
        $this->actingAs($this->usuario($role));

        $this->post('/ventas/'.$venta->id.'/anular', ['pin_supervisor' => self::PIN])
            ->assertSessionHasErrors('motivo');

        $this->assertSame(Venta::ESTADO_PAGADA, $venta->fresh()->status);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesDeAdminYRecepcion')]
    public function test_un_pin_propio_que_no_es_de_supervisor_no_anula(string $role): void
    {
        $this->supervisor();
        $venta = $this->venta();
        $this->actingAs($this->usuario($role, '7391'));

        // En modo estricto el PIN propio de admin o recepcion no basta: solo el de un supervisor (alvaro).
        $this->post('/ventas/'.$venta->id.'/anular', ['motivo' => 'Prueba A6 PIN propio', 'pin_supervisor' => '7391'])
            ->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(Venta::ESTADO_PAGADA, $venta->fresh()->status);
    }

    public function test_alvaro_anula_tecleando_su_propio_pin_de_supervisor(): void
    {
        $borrador = $this->venta(Venta::ESTADO_BORRADOR);
        $alvaro = $this->usuario('alvaro', '7391');
        $this->actingAs($alvaro);

        // Alvaro es supervisor: su propio PIN es el PIN de autorizacion (y siempre lo teclea).
        $this->post('/ventas/'.$borrador->id.'/anular', ['motivo' => 'Prueba A6 alvaro', 'pin_supervisor' => '7391'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_ANULADA, $borrador->fresh()->status);
        $this->assertSame($alvaro->id, (int) $borrador->fresh()->anulada_por);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConAcceso')]
    public function test_admin_recepcion_y_alvaro_anulan_con_motivo_y_pin_de_alvaro(string $role): void
    {
        $this->supervisor();
        $borrador = $this->venta(Venta::ESTADO_BORRADOR);
        $actor = $this->usuario($role);
        $this->actingAs($actor);

        $this->post('/ventas/'.$borrador->id.'/anular', $this->conPin('Motivo A6 documentado'))
            ->assertRedirect()->assertSessionHas('success');

        $despues = $borrador->fresh();
        $this->assertSame(Venta::ESTADO_ANULADA, $despues->status);
        $this->assertSame('Motivo A6 documentado', $despues->motivo_anulacion);
        $this->assertSame($actor->id, (int) $despues->anulada_por);
    }

    // ------------------------------------------------------------------ bitacora

    public function test_la_anulacion_registra_solicitante_autorizador_motivo_y_estados(): void
    {
        $alvaro = $this->supervisor();
        $borrador = $this->venta(Venta::ESTADO_BORRADOR);
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/ventas/'.$borrador->id.'/anular', $this->conPin('Cliente cambió de opinión'))->assertSessionHas('success');

        $fila = \App\Models\BitacoraAccion::where('accion', 'venta.anular')->where('documento_id', $borrador->id)->sole();
        $this->assertSame('ejecutada', $fila->resultado);
        $this->assertSame($recepcion->id, $fila->usuario_id);
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('venta', $fila->documento_tipo);
        $this->assertSame('Cliente cambió de opinión', $fila->motivo);
        $this->assertSame(Venta::ESTADO_BORRADOR, $fila->antes['status']);
        $this->assertEquals(100, $fila->antes['total']);
        $this->assertSame(Venta::ESTADO_ANULADA, $fila->despues['status']);
        // anulada_por sigue siendo quien la pidió; el autorizador queda en la bitácora.
        $this->assertSame($recepcion->id, (int) $borrador->fresh()->anulada_por);
    }

    public function test_un_pin_incorrecto_deja_pin_fallido_y_ninguna_anulacion_ejecutada(): void
    {
        $this->supervisor();
        $venta = $this->venta();
        $admin = $this->usuario('admin');
        $this->actingAs($admin);

        $this->post('/ventas/'.$venta->id.'/anular', ['motivo' => 'Prueba de PIN incorrecto', 'pin_supervisor' => '0000'])
            ->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(Venta::ESTADO_PAGADA, $venta->fresh()->status);
        $this->assertSame(1, \App\Models\BitacoraAccion::where('accion', 'venta.anular')->where('resultado', 'pin_fallido')->where('usuario_id', $admin->id)->where('documento_id', $venta->id)->count());
        $this->assertSame(0, \App\Models\BitacoraAccion::where('accion', 'venta.anular')->where('resultado', 'ejecutada')->where('documento_id', $venta->id)->count());
    }

    public function test_un_delegado_de_la_accion_puede_dar_el_pin_y_queda_registrado(): void
    {
        $this->supervisor();
        $delegado = $this->usuario('admin', '5582');
        \App\Models\AccionAutorizador::create(['accion' => 'venta.anular', 'user_id' => $delegado->id]);
        $borrador = $this->venta(Venta::ESTADO_BORRADOR);
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/ventas/'.$borrador->id.'/anular', ['motivo' => 'Autoriza el delegado', 'pin_supervisor' => '5582'])
            ->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_ANULADA, $borrador->fresh()->status);
        $fila = \App\Models\BitacoraAccion::where('accion', 'venta.anular')->where('documento_id', $borrador->id)->sole();
        $this->assertSame($delegado->id, $fila->autorizado_por);
    }

    // --------------------------------------------------------------------- vista

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConAcceso')]
    public function test_el_historial_muestra_el_control_de_anular_a_admin_recepcion_y_alvaro(string $role): void
    {
        $venta = $this->venta();
        $this->actingAs($this->usuario($role));

        $this->get('/historial-ventas')->assertOk()
            ->assertSee('anularId = '.$venta->id, false)
            ->assertSee('Anular Factura');
    }

    public function test_el_historial_oculta_el_control_de_anular_al_contador(): void
    {
        $venta = $this->venta();
        $this->actingAs($this->usuario('contador'));

        // El contador sigue viendo el historial (lectura), pero sin boton ni modal de anulacion.
        $this->get('/historial-ventas')->assertOk()
            ->assertSee('INV-'.str_pad((string) $venta->id, 5, '0', STR_PAD_LEFT))
            ->assertDontSee('anularId = '.$venta->id, false)
            ->assertDontSee('Anular Factura')
            ->assertDontSee('/anular', false);
    }
}
