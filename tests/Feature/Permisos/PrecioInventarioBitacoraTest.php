<?php

namespace Tests\Feature\Permisos;

use App\Models\Articulo;
use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Fase D: el precio de un articulo (precio_c, precio_usd) queda en la bitacora al crearse y, al cambiar,
 * exige motivo y guarda antes y despues. Una edicion que no toca el precio no exige motivo ni registra.
 * El costo no se edita aqui: lo dicta el ledger y cambia por compras, mermas y apertura (ya instrumentadas).
 */
class PrecioInventarioBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Usuario::create([
            'name' => 'D6 admin', 'email' => uniqid('d6a').'@d6.test', 'password' => 'clave-segura-1',
            'role' => 'admin', 'role_id' => Rol::firstOrCreate(['name' => 'D6 admin'])->id, 'is_active' => true,
        ]);
        $this->actingAs($this->admin);
    }

    private function articulo(array $extra = []): Articulo
    {
        return Articulo::create(array_merge([
            'producto' => 'Articulo D6 '.uniqid(), 'type' => 'producto_venta', 'precio_c' => 100, 'precio_usd' => 3,
            'existencia_actual' => 0, 'current_volume' => 0, 'stock_min' => 0,
        ], $extra));
    }

    private function cuerpo(Articulo $a, array $extra = []): array
    {
        return array_merge(['producto' => $a->producto, 'precio_c' => 100, 'precio_usd' => 3], $extra);
    }

    public function test_el_alta_de_un_articulo_registra_su_precio_inicial(): void
    {
        $this->postJson('/inventario', ['producto' => 'Alta D6', 'type' => 'producto_venta', 'precio_c' => 55.5, 'precio_usd' => 1.5])->assertOk();

        $a = Articulo::where('producto', 'Alta D6')->sole();
        $fila = BitacoraAccion::where('accion', 'inventario.precio')->where('documento_id', $a->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertNull($fila->antes);
        $this->assertEquals(55.5, $fila->despues['precio_c']);
        $this->assertEquals(1.5, $fila->despues['precio_usd']);
    }

    public function test_un_cambio_de_precio_sin_motivo_se_rechaza_y_no_cambia_nada(): void
    {
        $a = $this->articulo();

        foreach ([[], ['motivo' => ''], ['motivo' => '  '], ['motivo' => 'abc']] as $extra) {
            $this->putJson('/inventario/'.$a->id, $this->cuerpo($a, ['precio_c' => 150] + $extra))
                ->assertStatus(422)->assertJsonValidationErrors('motivo');
        }

        $this->assertEquals(100, $a->fresh()->precio_c);
        $this->assertSame(0, BitacoraAccion::where('accion', 'inventario.precio')->where('documento_id', $a->id)->count());
    }

    public function test_un_cambio_de_precio_con_motivo_guarda_antes_despues_y_motivo(): void
    {
        $a = $this->articulo();

        $this->putJson('/inventario/'.$a->id, $this->cuerpo($a, ['precio_c' => 150, 'precio_usd' => 4.25, 'motivo' => 'Sube el costo del proveedor']))->assertOk();

        $this->assertEquals(150, $a->fresh()->precio_c);
        $fila = BitacoraAccion::where('accion', 'inventario.precio')->where('documento_id', $a->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertSame('Sube el costo del proveedor', $fila->motivo);
        $this->assertEquals(100, $fila->antes['precio_c']);
        $this->assertEquals(3, $fila->antes['precio_usd']);
        $this->assertEquals(150, $fila->despues['precio_c']);
        $this->assertEquals(4.25, $fila->despues['precio_usd']);
    }

    public function test_editar_sin_tocar_el_precio_no_exige_motivo_ni_registra(): void
    {
        $a = $this->articulo();

        $this->putJson('/inventario/'.$a->id, $this->cuerpo($a, ['producto' => 'Solo cambia el nombre']))->assertOk();

        $this->assertSame('Solo cambia el nombre', $a->fresh()->producto);
        $this->assertSame(0, BitacoraAccion::where('accion', 'inventario.precio')->where('documento_id', $a->id)->count());
    }

    public function test_si_la_bitacora_falla_el_precio_no_cambia(): void
    {
        $a = $this->articulo();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->putJson('/inventario/'.$a->id, $this->cuerpo($a, ['precio_c' => 150, 'motivo' => 'Cambio que debe revertirse']))->assertStatus(500);

        $this->assertEquals(100, $a->fresh()->precio_c);
    }
}
