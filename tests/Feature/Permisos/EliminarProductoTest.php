<?php

namespace Tests\Feature\Permisos;

use App\Models\AccionAutorizador;
use App\Models\Articulo;
use App\Models\BitacoraAccion;
use App\Models\Lote;
use App\Models\Rol;
use App\Models\StockLedger;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * D7: eliminar un producto (DELETE /inventario/{id}) es solo de admin y alvaro, exige el PIN de un
 * autorizador (tambien Alvaro teclea el suyo) y motivo obligatorio, y queda en la bitacora.
 * No se elimina un articulo con existencias, lotes, kardex o formulas.
 */
class EliminarProductoTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private const PIN_PROPIO = '9137';

    private function usuario(string $role, ?string $pin = self::PIN_PROPIO): Usuario
    {
        return Usuario::create([
            'name' => 'D7 '.$role,
            'email' => uniqid('d7'.$role).'@d7.test',
            'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D7 '.$role])->id,
            'is_active' => true,
        ]);
    }

    private function alvaro(): Usuario
    {
        return $this->usuario('alvaro', self::PIN_ALVARO);
    }

    private function producto(array $extra = []): Articulo
    {
        return Articulo::create(array_merge([
            'producto' => 'Producto D7 '.uniqid(), 'type' => 'producto_venta', 'precio_c' => 100,
            'existencia_actual' => 0, 'current_volume' => 0, 'stock_min' => 0,
        ], $extra));
    }

    private function eliminar(Articulo $a, array $cuerpo)
    {
        return $this->deleteJson('/inventario/'.$a->id, $cuerpo);
    }

    /** @return array<string, array{string}> */
    public static function rolesConAcceso(): array
    {
        return ['admin' => ['admin'], 'alvaro' => ['alvaro']];
    }

    /** @return array<string, array{string}> */
    public static function rolesSinAcceso(): array
    {
        return ['recepcion' => ['recepcion'], 'estilista' => ['estilista'], 'contador' => ['contador']];
    }

    #[DataProvider('rolesSinAcceso')]
    public function test_recepcion_estilista_y_contador_no_eliminan(string $role): void
    {
        $this->alvaro();
        $a = $this->producto();
        $this->actingAs($this->usuario($role));

        $this->eliminar($a, ['motivo' => 'Producto descontinuado', 'pin_supervisor' => self::PIN_ALVARO])->assertForbidden();

        $this->assertNotNull(Articulo::find($a->id));
        $this->assertSame(0, BitacoraAccion::where('accion', 'producto.eliminar')->where('documento_id', $a->id)->count());
    }

    #[DataProvider('rolesConAcceso')]
    public function test_con_motivo_y_pin_de_autorizador_se_elimina_y_queda_en_la_bitacora(string $role): void
    {
        $alvaro = $this->alvaro();
        $a = $this->producto(['codigo' => 'D7-'.uniqid()]);
        $actor = $role === 'alvaro' ? $alvaro : $this->usuario($role);
        $this->actingAs($actor);

        $this->eliminar($a, ['motivo' => 'Producto descontinuado', 'pin_supervisor' => self::PIN_ALVARO])->assertOk();

        $this->assertNull(Articulo::find($a->id));
        $this->assertNotNull(Articulo::withTrashed()->find($a->id), 'La baja es lógica.');
        $fila = BitacoraAccion::where('accion', 'producto.eliminar')->where('documento_id', $a->id)->sole();
        $this->assertSame('operativo', $fila->ambito);
        $this->assertSame($actor->id, $fila->usuario_id);
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('Producto descontinuado', $fila->motivo);
        $this->assertSame($a->producto, $fila->antes['producto']);
        $this->assertTrue($fila->despues['eliminado']);
    }

    public function test_alvaro_tambien_teclea_su_pin(): void
    {
        $alvaro = $this->alvaro();
        $a = $this->producto();
        $this->actingAs($alvaro);

        $this->eliminar($a, ['motivo' => 'Producto descontinuado'])->assertStatus(422)->assertJsonValidationErrors('pin_supervisor');
        $this->assertNotNull(Articulo::find($a->id));
    }

    public function test_sin_motivo_o_con_motivo_corto_no_elimina(): void
    {
        $this->alvaro();
        $a = $this->producto();
        $this->actingAs($this->usuario('admin'));

        foreach ([[], ['motivo' => ''], ['motivo' => 'abc']] as $extra) {
            $this->eliminar($a, $extra + ['pin_supervisor' => self::PIN_ALVARO])->assertStatus(422)->assertJsonValidationErrors('motivo');
        }

        $this->assertNotNull(Articulo::find($a->id));
        $this->assertSame(0, BitacoraAccion::where('accion', 'producto.eliminar')->where('documento_id', $a->id)->count());
    }

    public function test_el_pin_propio_de_admin_no_vale_y_queda_pin_fallido(): void
    {
        $this->alvaro();
        $a = $this->producto();
        $admin = $this->usuario('admin');
        $this->actingAs($admin);

        $this->eliminar($a, ['motivo' => 'Producto descontinuado', 'pin_supervisor' => self::PIN_PROPIO])
            ->assertStatus(422)->assertJsonValidationErrors('pin_supervisor');

        $this->assertNotNull(Articulo::find($a->id));
        $this->assertSame(1, BitacoraAccion::where('accion', 'producto.eliminar')->where('resultado', 'pin_fallido')->where('usuario_id', $admin->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'producto.eliminar')->where('resultado', 'ejecutada')->where('documento_id', $a->id)->count());
    }

    public function test_un_delegado_de_la_accion_autoriza(): void
    {
        $this->alvaro();
        $delegado = $this->usuario('contador', '5582');
        AccionAutorizador::create(['accion' => 'producto.eliminar', 'user_id' => $delegado->id]);
        $a = $this->producto();
        $this->actingAs($this->usuario('admin'));

        $this->eliminar($a, ['motivo' => 'Autoriza el delegado', 'pin_supervisor' => '5582'])->assertOk();

        $this->assertSame($delegado->id, BitacoraAccion::where('accion', 'producto.eliminar')->where('documento_id', $a->id)->sole()->autorizado_por);
    }

    public function test_no_se_elimina_un_articulo_con_existencias_lotes_o_kardex(): void
    {
        $this->alvaro();
        $this->actingAs($this->usuario('admin'));
        $conExistencia = $this->producto(['existencia_actual' => 3]);
        $conVolumen = $this->producto(['current_volume' => 20]);
        $conLote = $this->producto();
        Lote::create(['item_id' => $conLote->id, 'lote' => 'D7', 'fecha_entrada' => today(), 'cantidad_entrada' => 1, 'cantidad_disponible' => 0, 'costo_unitario' => 50]);
        $conKardex = $this->producto();
        StockLedger::registrarApertura($conKardex, auth()->id());

        foreach ([$conExistencia, $conVolumen, $conLote, $conKardex] as $articulo) {
            $this->eliminar($articulo, ['motivo' => 'Intento con historial', 'pin_supervisor' => self::PIN_ALVARO])
                ->assertStatus(422)->assertJsonValidationErrors('producto');
            $this->assertNotNull(Articulo::find($articulo->id), $articulo->producto);
            $this->assertSame(0, BitacoraAccion::where('accion', 'producto.eliminar')->where('resultado', 'ejecutada')->where('documento_id', $articulo->id)->count());
        }
    }
}
