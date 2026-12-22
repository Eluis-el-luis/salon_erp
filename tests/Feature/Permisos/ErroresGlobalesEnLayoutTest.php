<?php

namespace Tests\Feature\Permisos;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Los errores de validacion (back()->withErrors) deben verse en TODAS las pantallas. Antes solo los imprimian
 * las ~28 vistas que leen $errors; en las demas (POS, agenda, clientes, inventario...) el rechazo era mudo.
 * La plantilla general los muestra y no los duplica donde la vista ya los imprime.
 *
 * Se usa una ruta de prueba que hace redirect()->withErrors(), igual que un formulario rechazado, y se sigue la
 * redireccion hasta la pantalla de destino.
 */
class ErroresGlobalesEnLayoutTest extends TestCase
{
    use DatabaseTransactions;

    private const MENSAJE = 'La conciliacion NO cuadra por C$ 200.00 (prueba de errores globales)';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__prueba-errores/{destino}', function (string $destino) {
            return redirect('/'.$destino)->withErrors([
                'error' => self::MENSAJE,
                'fecha' => 'La fecha no es valida (prueba)',
            ]);
        });
    }

    private function usuario(string $role = 'recepcion'): Usuario
    {
        return Usuario::create([
            'name' => 'Err '.$role, 'email' => uniqid('er'.$role).'@er.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'Err '.$role])->id, 'is_active' => true,
        ]);
    }

    public function test_una_pantalla_que_no_imprime_errors_los_muestra_por_la_plantilla_general(): void
    {
        // /pos y /agenda no leen $errors en su vista.
        foreach (['pos', 'agenda'] as $pantalla) {
            $this->followingRedirects()->actingAs($this->usuario())->get('/__prueba-errores/'.$pantalla)
                ->assertOk()
                ->assertSee('data-errores-globales', false)
                ->assertSee(self::MENSAJE, false)
                ->assertSee('La fecha no es valida (prueba)', false);
        }
    }

    public function test_una_pantalla_que_ya_imprime_sus_errores_no_los_duplica(): void
    {
        // /caja-chica ya imprime $errors en su vista: cada mensaje aparece una sola vez.
        $html = $this->followingRedirects()->actingAs($this->usuario())->get('/__prueba-errores/caja-chica')
            ->assertOk()
            ->assertSee(self::MENSAJE, false)
            ->getContent();

        $this->assertSame(1, substr_count($html, self::MENSAJE), 'El error se duplica entre la vista y la plantilla general.');
        $this->assertSame(1, substr_count($html, 'La fecha no es valida (prueba)'));
        $this->assertStringNotContainsString('data-errores-globales', $html);
    }

    public function test_sin_errores_no_aparece_el_aviso(): void
    {
        $this->actingAs($this->usuario())->get('/pos')
            ->assertOk()
            ->assertDontSee('data-errores-globales', false);
    }
}
