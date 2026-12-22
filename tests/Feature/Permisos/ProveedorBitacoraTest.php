<?php

namespace Tests\Feature\Permisos;

use App\Models\Articulo;
use App\Models\BitacoraAccion;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * POST/PUT/DELETE /proveedores: alta y cambio de datos o condiciones de credito dejan fila (`proveedor.cambio`) con
 * antes y despues; la baja exige motivo. El registro va en la misma transaccion que el cambio.
 */
class ProveedorBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private const MOTIVO = 'Ya no nos surte';

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'PV '.$role, 'email' => uniqid('pv'.$role).'@pv.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'PV '.$role])->id, 'is_active' => true,
        ]);
    }

    private function datos(array $extra = []): array
    {
        return array_replace(['name' => 'Distribuidora PV '.uniqid(), 'credit_days' => 15, 'phone' => '88880000'], $extra);
    }

    private function crear(Usuario $actor, array $extra = []): Proveedor
    {
        $datos = $this->datos($extra);
        $this->actingAs($actor)->postJson('/proveedores', $datos)->assertOk();

        return Proveedor::where('name', $datos['name'])->sole();
    }

    public function test_el_alta_deja_su_fila_con_o_sin_motivo(): void
    {
        $actor = $this->usuario('admin');

        $p = $this->crear($actor);
        $fila = BitacoraAccion::where('accion', 'proveedor.cambio')->where('documento_id', $p->id)->sole();
        $this->assertSame($actor->id, $fila->usuario_id);
        $this->assertNull($fila->motivo, 'El alta no exige motivo.');
        $this->assertSame('alta', $fila->despues['operacion']);
        $this->assertSame(15, (int) $fila->despues['credit_days']);
        $this->assertSame('operativo', $fila->ambito);

        $q = $this->crear($actor, ['motivo' => 'Nuevo proveedor de tintes']);
        $this->assertSame('Nuevo proveedor de tintes', BitacoraAccion::where('accion', 'proveedor.cambio')->where('documento_id', $q->id)->value('motivo'));
    }

    public function test_editar_las_condiciones_de_credito_guarda_antes_y_despues(): void
    {
        $actor = $this->usuario('admin');
        $p = $this->crear($actor);

        $this->actingAs($actor)->putJson('/proveedores/'.$p->id, $this->datos(['name' => $p->name, 'credit_days' => 45, 'motivo' => 'Negociado a 45 dias']))->assertOk();

        $fila = BitacoraAccion::where('accion', 'proveedor.cambio')->where('documento_id', $p->id)->latest('id')->first();
        $this->assertSame('edicion', $fila->antes['operacion']);
        $this->assertSame(15, (int) $fila->antes['credit_days']);
        $this->assertSame(45, (int) $fila->despues['credit_days']);
        $this->assertSame('Negociado a 45 dias', $fila->motivo);
        $this->assertSame(45, (int) $p->fresh()->credit_days);
    }

    public function test_la_baja_exige_motivo_y_lo_deja_en_la_bitacora(): void
    {
        $actor = $this->usuario('admin');
        $p = $this->crear($actor);

        foreach ([[], ['motivo' => ''], ['motivo' => 'abc']] as $cuerpo) {
            $r = $this->actingAs($actor)->deleteJson('/proveedores/'.$p->id, $cuerpo);
            $this->assertSame(422, $r->getStatusCode());
            $this->assertNotEmpty($r->json('errors.motivo'));
        }
        $this->assertNotNull(Proveedor::find($p->id), 'Sin motivo no se elimina.');

        $this->actingAs($actor)->deleteJson('/proveedores/'.$p->id, ['motivo' => self::MOTIVO])->assertOk();

        $this->assertNull(Proveedor::find($p->id));
        $fila = BitacoraAccion::where('accion', 'proveedor.cambio')->where('documento_id', $p->id)->latest('id')->first();
        $this->assertSame(self::MOTIVO, $fila->motivo);
        $this->assertSame('baja', $fila->antes['operacion']);
        $this->assertSame($p->name, $fila->antes['name']);
    }

    public function test_un_proveedor_con_articulos_no_se_elimina_ni_deja_fila(): void
    {
        $actor = $this->usuario('admin');
        $p = $this->crear($actor);
        Articulo::create([
            'producto' => 'Tinte PV', 'type' => 'producto_venta', 'precio_c' => 100, 'precio_usd' => 0, 'existencia_actual' => 0,
            'is_fractionable' => false, 'unit_measure' => 'und', 'total_volume' => 0, 'current_volume' => 0, 'provider_id' => $p->id,
        ]);
        $filas = BitacoraAccion::where('accion', 'proveedor.cambio')->count();

        $r = $this->actingAs($actor)->deleteJson('/proveedores/'.$p->id, ['motivo' => self::MOTIVO]);

        $this->assertSame(422, $r->getStatusCode());
        $this->assertEmpty($r->json('errors.motivo') ?? [], 'El rechazo es por la historia, no por el motivo.');
        $this->assertNotNull(Proveedor::find($p->id));
        $this->assertSame($filas, BitacoraAccion::where('accion', 'proveedor.cambio')->count());
    }

    public function test_si_la_bitacora_falla_no_cambia_ni_se_elimina_el_proveedor(): void
    {
        $actor = $this->usuario('admin');
        $p = $this->crear($actor);
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->actingAs($actor)->postJson('/proveedores', $this->datos(['name' => 'No debe existir PV']))->assertStatus(500);
        $this->assertNull(Proveedor::where('name', 'No debe existir PV')->first());

        $this->actingAs($actor)->putJson('/proveedores/'.$p->id, $this->datos(['name' => 'Cambio que no debe quedar', 'credit_days' => 90]))->assertStatus(500);
        $this->assertSame($p->name, $p->fresh()->name);
        $this->assertSame(15, (int) $p->fresh()->credit_days);

        $this->actingAs($actor)->deleteJson('/proveedores/'.$p->id, ['motivo' => self::MOTIVO])->assertStatus(500);
        $this->assertNotNull(Proveedor::find($p->id));
    }

    public function test_solo_admin_y_alvaro_cambian_proveedores(): void
    {
        foreach (['admin', 'alvaro'] as $rol) {
            $this->crear($this->usuario($rol));
        }
        $cuenta = BitacoraAccion::where('accion', 'proveedor.cambio')->count();
        $p = Proveedor::create(['name' => 'Ya existente PV', 'credit_days' => 30]);

        foreach (['contador', 'recepcion', 'estilista'] as $rol) {
            $actor = $this->usuario($rol);
            $this->actingAs($actor)->postJson('/proveedores', $this->datos())->assertForbidden();
            $this->actingAs($actor)->putJson('/proveedores/'.$p->id, $this->datos(['name' => $p->name]))->assertForbidden();
            $this->actingAs($actor)->deleteJson('/proveedores/'.$p->id, ['motivo' => self::MOTIVO])->assertForbidden();
        }

        $this->assertNotNull(Proveedor::find($p->id));
        $this->assertSame($cuenta, BitacoraAccion::where('accion', 'proveedor.cambio')->count());
    }
}
