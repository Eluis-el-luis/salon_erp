<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\CuentaContable;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Catalogo de cuentas (POST/PUT/DELETE /catalogo y POST /catalogo/importar): cada cambio deja su fila en la bitacora
 * (accion `catalogo.cuenta`) dentro de la misma transaccion del catalogo. Editar y eliminar exigen motivo; el alta y la
 * importacion lo aceptan sin exigirlo. Esta prueba NO usa ConMotivoDeCatalogo: el motivo es justo lo que se verifica.
 */
class CatalogoCuentaBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private const MOTIVO = 'Ajuste pedido por el contador';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
    }

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'CC '.$role, 'email' => uniqid('cc'.$role).'@cc.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'CC '.$role])->id, 'is_active' => true,
        ]);
    }

    private function datos(array $extra = []): array
    {
        return array_replace([
            'codigo' => '6.92', 'nombre' => 'Cuenta de prueba CC', 'tipo' => 'gasto', 'naturaleza' => 'deudora',
            'cuenta_padre_id' => CuentaContable::where('codigo', '6')->value('id'), 'permite_movimiento' => true, 'activa' => true,
        ], $extra);
    }

    private function crear(Usuario $actor, array $extra = []): CuentaContable
    {
        $this->actingAs($actor)->postJson('/catalogo', $this->datos($extra))->assertCreated();

        return CuentaContable::where('codigo', $extra['codigo'] ?? '6.92')->sole();
    }

    private function xlsx(array $filas): UploadedFile
    {
        $nombre = 'cc_import_'.uniqid().'.xlsx';
        $contenido = array_merge([['codigo', 'nombre', 'tipo', 'naturaleza', 'codigo_padre', 'permite_movimiento', 'activa']], $filas);
        Excel::store(new class($contenido) implements FromArray
        {
            public function __construct(private array $filas) {}

            public function array(): array
            {
                return $this->filas;
            }
        }, $nombre, 'local');

        return new UploadedFile(Storage::disk('local')->path($nombre), $nombre, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function fallaLaBitacora(): void
    {
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });
    }

    public function test_el_alta_deja_su_fila_con_o_sin_motivo(): void
    {
        $contador = $this->usuario('contador');

        $cuenta = $this->crear($contador);
        $fila = BitacoraAccion::where('accion', 'catalogo.cuenta')->where('documento_id', $cuenta->id)->sole();
        $this->assertSame($contador->id, $fila->usuario_id);
        $this->assertNull($fila->motivo, 'El alta no exige motivo.');
        $this->assertSame('alta', $fila->despues['operacion']);
        $this->assertSame('6.92', $fila->despues['codigo']);
        $this->assertSame('contable', $fila->ambito);

        $this->actingAs($contador)->postJson('/catalogo', $this->datos(['codigo' => '6.93', 'motivo' => 'Nueva partida de gasto']))->assertCreated();
        $conMotivo = BitacoraAccion::where('accion', 'catalogo.cuenta')->latest('id')->first();
        $this->assertSame('Nueva partida de gasto', $conMotivo->motivo);
    }

    public function test_editar_sin_motivo_o_con_motivo_corto_no_cambia_nada(): void
    {
        $contador = $this->usuario('contador');
        $cuenta = $this->crear($contador);
        $filasAntes = BitacoraAccion::where('accion', 'catalogo.cuenta')->count();

        foreach ([[], ['motivo' => ''], ['motivo' => 'abc']] as $motivo) {
            $r = $this->actingAs($contador)->putJson('/catalogo/'.$cuenta->id, $this->datos(['nombre' => 'Nombre nuevo']) + $motivo);
            $this->assertSame(422, $r->getStatusCode(), substr($r->getContent(), 0, 400));
            $this->assertNotEmpty($r->json('errors.motivo'));
        }

        $this->assertSame('Cuenta de prueba CC', $cuenta->fresh()->nombre);
        $this->assertSame($filasAntes, BitacoraAccion::where('accion', 'catalogo.cuenta')->count());
    }

    public function test_editar_con_motivo_guarda_antes_y_despues(): void
    {
        $contador = $this->usuario('contador');
        $cuenta = $this->crear($contador);

        $this->actingAs($contador)->putJson('/catalogo/'.$cuenta->id, $this->datos(['nombre' => 'Nombre nuevo', 'motivo' => self::MOTIVO]))->assertOk();

        $fila = BitacoraAccion::where('accion', 'catalogo.cuenta')->where('documento_id', $cuenta->id)->latest('id')->first();
        $this->assertSame(self::MOTIVO, $fila->motivo);
        $this->assertSame('edicion', $fila->antes['operacion']);
        $this->assertSame('Cuenta de prueba CC', $fila->antes['nombre']);
        $this->assertSame('Nombre nuevo', $fila->despues['nombre']);
        $this->assertSame('Nombre nuevo', $cuenta->fresh()->nombre);
    }

    public function test_renombrar_una_cuenta_del_sistema_tambien_se_registra(): void
    {
        $contador = $this->usuario('contador');
        $sistema = CuentaContable::where('is_system_account', true)->orderBy('id')->first()
            ?? tap(CuentaContable::where('codigo', '6')->firstOrFail(), fn ($c) => $c->forceFill(['is_system_account' => true])->save());
        $nombreAntes = $sistema->nombre;

        $this->actingAs($contador)->putJson('/catalogo/'.$sistema->id, ['nombre' => 'Nombre autorizado', 'motivo' => self::MOTIVO])->assertOk();

        $fila = BitacoraAccion::where('accion', 'catalogo.cuenta')->where('documento_id', $sistema->id)->sole();
        $this->assertSame($nombreAntes, $fila->antes['nombre']);
        $this->assertSame('Nombre autorizado', $fila->despues['nombre']);
    }

    public function test_eliminar_exige_motivo_y_deja_la_baja_en_la_bitacora(): void
    {
        $contador = $this->usuario('contador');
        $cuenta = $this->crear($contador);

        $r = $this->actingAs($contador)->deleteJson('/catalogo/'.$cuenta->id);
        $this->assertSame(422, $r->getStatusCode());
        $this->assertNotNull(CuentaContable::find($cuenta->id), 'Sin motivo no se elimina.');

        $this->actingAs($contador)->deleteJson('/catalogo/'.$cuenta->id, ['motivo' => self::MOTIVO])->assertOk();

        $this->assertNull(CuentaContable::find($cuenta->id));
        $fila = BitacoraAccion::where('accion', 'catalogo.cuenta')->where('documento_id', $cuenta->id)->latest('id')->first();
        $this->assertSame(self::MOTIVO, $fila->motivo);
        $this->assertSame('baja', $fila->antes['operacion']);
        $this->assertSame('6.92', $fila->antes['codigo']);
    }

    public function test_una_cuenta_protegida_no_se_elimina_ni_deja_fila(): void
    {
        $contador = $this->usuario('contador');
        $protegida = CuentaContable::where('is_system_account', true)->first()
            ?? tap(CuentaContable::where('codigo', '6')->firstOrFail(), fn ($c) => $c->forceFill(['is_system_account' => true])->save());
        $filasAntes = BitacoraAccion::where('accion', 'catalogo.cuenta')->count();

        $this->actingAs($contador)->deleteJson('/catalogo/'.$protegida->id, ['motivo' => self::MOTIVO])->assertForbidden();

        $this->assertNotNull(CuentaContable::find($protegida->id));
        $this->assertSame($filasAntes, BitacoraAccion::where('accion', 'catalogo.cuenta')->count());
    }

    public function test_si_la_bitacora_falla_el_alta_no_deja_cuenta(): void
    {
        $contador = $this->usuario('contador');
        $this->fallaLaBitacora();

        $this->actingAs($contador)->postJson('/catalogo', $this->datos())->assertStatus(500);

        $this->assertNull(CuentaContable::where('codigo', '6.92')->first());
    }

    public function test_si_la_bitacora_falla_la_edicion_y_la_baja_se_revierten(): void
    {
        $contador = $this->usuario('contador');
        $cuenta = $this->crear($contador);
        $this->fallaLaBitacora();

        $this->actingAs($contador)->putJson('/catalogo/'.$cuenta->id, $this->datos(['nombre' => 'Nombre nuevo', 'motivo' => self::MOTIVO]))->assertStatus(500);
        $this->assertSame('Cuenta de prueba CC', $cuenta->fresh()->nombre);

        $this->actingAs($contador)->deleteJson('/catalogo/'.$cuenta->id, ['motivo' => self::MOTIVO])->assertStatus(500);
        $this->assertNotNull(CuentaContable::find($cuenta->id), 'La cuenta sigue ahi si la bitacora falla.');
    }

    public function test_importar_deja_una_fila_con_el_resumen(): void
    {
        $contador = $this->usuario('contador');
        $archivo = $this->xlsx([
            ['9.7', 'Gastos de Marketing Test', 'gasto', 'deudora', '', '0', '1'],
            ['9.7.1', 'Redes Sociales', 'gasto', 'deudora', '9.7', '1', '1'],
        ]);

        $this->actingAs($contador)->from('/catalogo')->post('/catalogo/importar', ['archivo' => $archivo, 'motivo' => 'Carga inicial del contador'])
            ->assertSessionHas('success');

        $this->assertNotNull(CuentaContable::where('codigo', '9.7.1')->first());
        $fila = BitacoraAccion::where('accion', 'catalogo.cuenta')->latest('id')->first();
        $this->assertSame('importacion', $fila->despues['operacion']);
        $this->assertSame(2, $fila->despues['cuentas']);
        $this->assertSame('Carga inicial del contador', $fila->motivo);
        $this->assertSame($contador->id, $fila->usuario_id);
    }

    public function test_si_la_bitacora_falla_la_importacion_no_deja_cuentas(): void
    {
        $contador = $this->usuario('contador');
        $archivo = $this->xlsx([
            ['9.7', 'Gastos de Marketing Test', 'gasto', 'deudora', '', '0', '1'],
            ['9.7.1', 'Redes Sociales', 'gasto', 'deudora', '9.7', '1', '1'],
        ]);
        $this->fallaLaBitacora();

        $this->actingAs($contador)->from('/catalogo')->post('/catalogo/importar', ['archivo' => $archivo])->assertSessionHas('error');

        $this->assertNull(CuentaContable::where('codigo', '9.7')->first());
        $this->assertNull(CuentaContable::where('codigo', '9.7.1')->first());
    }

    public function test_solo_alvaro_y_contador_cambian_el_catalogo(): void
    {
        $cuenta = $this->crear($this->usuario('alvaro'));
        $this->assertSame(1, BitacoraAccion::where('accion', 'catalogo.cuenta')->count());

        foreach (['admin', 'recepcion', 'estilista'] as $rol) {
            $actor = $this->usuario($rol);
            $this->actingAs($actor)->postJson('/catalogo', $this->datos(['codigo' => '6.94']))->assertForbidden();
            $this->actingAs($actor)->putJson('/catalogo/'.$cuenta->id, $this->datos(['motivo' => self::MOTIVO]))->assertForbidden();
            $this->actingAs($actor)->deleteJson('/catalogo/'.$cuenta->id, ['motivo' => self::MOTIVO])->assertForbidden();
        }

        $this->assertNotNull(CuentaContable::find($cuenta->id));
        $this->assertSame(1, BitacoraAccion::where('accion', 'catalogo.cuenta')->count());
    }
}
