<?php

namespace Tests\Feature\Permisos;

use App\Models\Adelanto;
use App\Models\AsientoContable;
use App\Models\BitacoraAccion;
use App\Models\Cliente;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DELETE /adelantos/{id} (revertir un movimiento de adelanto o credito): motivo obligatorio, rastro en la bitacora
 * dentro de la misma transaccion y NUNCA dos reversiones del mismo movimiento ni la reversion de una reversion.
 */
class AdelantoRevertirBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private const MOTIVO = 'Movimiento registrado por error';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
    }

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'AR '.$role, 'email' => uniqid('ar'.$role).'@ar.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'AR '.$role])->id, 'is_active' => true,
        ]);
    }

    /**
     * ContabilidadService numera estos asientos con 'CXC-'.time(): dos movimientos dentro del mismo segundo chocan con
     * la restriccion unica (500 y rollback completo). Es un defecto aparte (ver docs/PLAN-ACTIVO.md); aqui se renumeran
     * los asientos ya creados para que las pruebas sean deterministas.
     */
    private function renumerar(): void
    {
        foreach (AsientoContable::where('modulo_origen', 'adelantos')->where('numero_asiento', 'like', 'CXC-%')->where('numero_asiento', 'not like', 'CXC-T%')->get() as $a) {
            DB::table('asientos_contables')->where('id', $a->id)->update(['numero_asiento' => 'CXC-T'.uniqid()]);
        }
    }

    /** Registra un movimiento por el flujo real (POST /adelantos) y lo devuelve. */
    private function movimiento(Usuario $actor, string $tipo = 'debe', int $monto = 200): Adelanto
    {
        $cliente = Cliente::create(['name' => 'Cliente AR '.uniqid(), 'phone' => '88880000']);
        $this->actingAs($actor)->postJson('/adelantos', [
            'client_id' => $cliente->id, 'type' => $tipo, 'date' => now()->toDateString(),
            'amount' => $monto, 'description' => 'Credito de prueba',
        ])->assertOk();
        $this->renumerar();

        return Adelanto::where('client_id', $cliente->id)->sole();
    }

    private function revertir(Usuario $actor, int $id, array $cuerpo = ['motivo' => self::MOTIVO])
    {
        $r = $this->actingAs($actor)->deleteJson('/adelantos/'.$id, $cuerpo);
        $this->renumerar();

        return $r;
    }

    private function asientosDe(Adelanto $a): int
    {
        return AsientoContable::where('modulo_origen', 'adelantos')->where('referencia_id', $a->id)->count();
    }

    public function test_revertir_con_motivo_crea_la_reversion_vinculada_y_deja_la_fila(): void
    {
        $actor = $this->usuario('recepcion');
        $orig = $this->movimiento($actor);

        $this->revertir($actor, $orig->id)->assertOk();

        $rev = Adelanto::where('reversa_de_id', $orig->id)->sole();
        $this->assertSame('haber', $rev->type);
        $this->assertEquals(200, $rev->amount);
        $this->assertSame(1, $this->asientosDe($rev), 'La reversion genera su asiento inverso.');

        $fila = BitacoraAccion::where('accion', 'adelanto.revertir')->where('documento_id', $orig->id)->sole();
        $this->assertSame($actor->id, $fila->usuario_id);
        $this->assertSame(self::MOTIVO, $fila->motivo);
        $this->assertSame('debe', $fila->antes['tipo']);
        $this->assertSame($rev->id, $fila->despues['reversion_id']);
        $this->assertSame('contable', $fila->ambito);
    }

    public function test_sin_motivo_o_con_motivo_corto_no_revierte_nada(): void
    {
        $actor = $this->usuario('recepcion');
        $orig = $this->movimiento($actor);

        foreach ([[], ['motivo' => ''], ['motivo' => 'abc']] as $cuerpo) {
            $r = $this->revertir($actor, $orig->id, $cuerpo);
            $this->assertSame(422, $r->getStatusCode(), substr($r->getContent(), 0, 600));
            $this->assertNotEmpty($r->json('errors.motivo'), 'La respuesta debe indicar el motivo.');
        }

        $this->assertSame(0, Adelanto::where('reversa_de_id', $orig->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'adelanto.revertir')->count());
    }

    public function test_un_movimiento_no_se_puede_revertir_dos_veces(): void
    {
        $actor = $this->usuario('recepcion');
        $orig = $this->movimiento($actor);
        $this->revertir($actor, $orig->id)->assertOk();
        $asientosAntes = AsientoContable::where('modulo_origen', 'adelantos')->count();

        $this->revertir($actor, $orig->id, ['motivo' => 'Segundo intento de revertir'])
            ->assertStatus(422)->assertJsonPath('errors.general.0', 'Este movimiento ya fue revertido; no se puede revertir dos veces.');

        $this->assertSame(1, Adelanto::where('reversa_de_id', $orig->id)->count());
        $this->assertSame($asientosAntes, AsientoContable::where('modulo_origen', 'adelantos')->count(), 'No se crea otro asiento.');
        $this->assertSame(1, BitacoraAccion::where('accion', 'adelanto.revertir')->count());
    }

    public function test_una_reversion_no_se_revierte(): void
    {
        $actor = $this->usuario('recepcion');
        $orig = $this->movimiento($actor);
        $this->revertir($actor, $orig->id)->assertOk();
        $rev = Adelanto::where('reversa_de_id', $orig->id)->sole();

        $this->revertir($actor, $rev->id, ['motivo' => 'Quiero deshacer la reversion'])
            ->assertStatus(422)->assertJsonPath('errors.general.0', 'Este movimiento ya es una reversión; no se puede revertir otra vez.');

        $this->assertSame(0, Adelanto::where('reversa_de_id', $rev->id)->count());
    }

    public function test_las_reversiones_antiguas_sin_columna_tambien_bloquean(): void
    {
        $actor = $this->usuario('recepcion');
        $orig = $this->movimiento($actor);
        // Reversion creada antes de la columna: solo la delata su descripcion.
        $vieja = Adelanto::create([
            'client_id' => $orig->client_id, 'type' => 'haber', 'date' => now()->toDateString(), 'amount' => 200,
            'description' => Adelanto::PREFIJO_REVERSION.$orig->id.': Credito de prueba',
        ]);

        $this->revertir($actor, $orig->id)->assertStatus(422);
        $this->revertir($actor, $vieja->id)->assertStatus(422);

        $this->assertSame(0, Adelanto::where('reversa_de_id', $orig->id)->count());
    }

    public function test_la_base_impide_dos_reversiones_del_mismo_movimiento(): void
    {
        $actor = $this->usuario('recepcion');
        $orig = $this->movimiento($actor);
        $datos = ['client_id' => $orig->client_id, 'type' => 'haber', 'date' => now()->toDateString(), 'amount' => 200, 'description' => 'x', 'reversa_de_id' => $orig->id];
        Adelanto::create($datos);

        $this->expectException(QueryException::class);
        DB::transaction(fn () => Adelanto::create($datos));
    }

    public function test_si_la_bitacora_falla_no_queda_reversion_ni_asiento(): void
    {
        $actor = $this->usuario('recepcion');
        $orig = $this->movimiento($actor);
        $asientosAntes = AsientoContable::where('modulo_origen', 'adelantos')->count();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->revertir($actor, $orig->id)->assertStatus(500);

        $this->assertSame(0, Adelanto::where('reversa_de_id', $orig->id)->count());
        $this->assertSame($asientosAntes, AsientoContable::where('modulo_origen', 'adelantos')->count());
    }

    public function test_roles_que_pueden_y_no_pueden_revertir(): void
    {
        foreach (['recepcion', 'contador', 'admin', 'alvaro'] as $rol) {
            $actor = $this->usuario($rol);
            $orig = $this->movimiento($actor);
            $this->revertir($actor, $orig->id)->assertOk();
        }

        $orig = $this->movimiento($this->usuario('alvaro'));
        $this->revertir($this->usuario('estilista'), $orig->id)->assertForbidden();
        $this->assertSame(0, Adelanto::where('reversa_de_id', $orig->id)->count());
    }
}
