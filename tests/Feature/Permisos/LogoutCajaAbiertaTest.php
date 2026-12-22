<?php

namespace Tests\Feature\Permisos;

use App\Models\Rol;
use App\Models\SesionCaja;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * El logout sigue bloqueado con una caja abierta, y el aviso (con enlace al arqueo) aparece en cualquier
 * pantalla: antes se enviaba como error de validacion y solo lo mostraban las pantallas que imprimen $errors.
 * La demo lo hace con session('error'), que la plantilla muestra en todas.
 */
class LogoutCajaAbiertaTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'Logout '.$role, 'email' => uniqid('lg'.$role).'@lg.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'Logout '.$role])->id, 'is_active' => true,
        ]);
    }

    private function abrirCaja(Usuario $u): void
    {
        SesionCaja::create(['user_id' => $u->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => Carbon::now()]);
    }

    public function test_con_caja_abierta_el_logout_se_bloquea_y_vuelve_a_la_pantalla_de_origen(): void
    {
        $u = $this->usuario('recepcion');
        $this->abrirCaja($u);

        $this->actingAs($u)->from('/agenda')->post('/logout')
            ->assertRedirect('/agenda')
            ->assertSessionHas('error')
            ->assertSessionHas('cerrar_caja_url', url('/caja/arqueo'));

        $this->assertAuthenticatedAs($u);
    }

    public function test_el_aviso_con_enlace_para_cerrar_la_caja_se_ve_en_cualquier_pantalla(): void
    {
        $u = $this->usuario('recepcion');
        $this->abrirCaja($u);

        // /pos y /agenda no imprimen $errors: antes el aviso no se veia en ellas.
        foreach (['/pos', '/agenda', '/caja-chica'] as $pantalla) {
            $this->actingAs($u)->from($pantalla)->post('/logout');
            $this->actingAs($u)->get($pantalla)
                ->assertOk()
                ->assertSee('Tienes una caja abierta', false)
                ->assertSee('href="'.url('/caja/arqueo').'"', false);
        }
    }

    public function test_el_aviso_no_se_repite_en_la_navegacion_siguiente(): void
    {
        $u = $this->usuario('recepcion');
        $this->abrirCaja($u);

        $this->actingAs($u)->from('/pos')->post('/logout');
        $this->get('/pos')->assertSee('Tienes una caja abierta', false);
        $this->get('/pos')->assertDontSee('Tienes una caja abierta', false);
    }

    public function test_sin_caja_abierta_el_logout_cierra_la_sesion(): void
    {
        $u = $this->usuario('recepcion');

        $this->actingAs($u)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_una_caja_cerrada_no_bloquea_el_logout(): void
    {
        $u = $this->usuario('recepcion');
        SesionCaja::create(['user_id' => $u->id, 'monto_apertura' => 0, 'estado' => 'cerrada', 'fecha_apertura' => Carbon::now(), 'fecha_cierre' => Carbon::now()]);

        $this->actingAs($u)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }
}
