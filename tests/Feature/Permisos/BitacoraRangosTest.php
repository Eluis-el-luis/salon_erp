<?php

namespace Tests\Feature\Permisos;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET /panel/api/bitacora con registros de varios dias, con y sin motivo, y con antes y despues nulos
 * o anidados (la forma de las filas reales de salon_erp del 2026-12-20). Fija que ningun rango falle y que
 * los nulos lleguen como null, no como error.
 */
class BitacoraRangosTest extends TestCase
{
    use DatabaseTransactions;

    private function alvaro(): Usuario
    {
        return Usuario::create([
            'name' => 'Rangos alvaro', 'email' => uniqid('rg').'@rg.test', 'password' => 'clave-segura-1',
            'role' => 'alvaro', 'role_id' => Rol::firstOrCreate(['name' => 'Rangos alvaro'])->id, 'is_active' => true,
        ]);
    }

    private function fila(string $accion, string $cuando, ?string $motivo, ?array $antes, ?array $despues, ?int $usuario, ?int $documento = null): void
    {
        DB::table('bitacora_acciones')->insert([
            'accion' => $accion, 'ambito' => config('bitacora.acciones')[$accion]['ambito'], 'resultado' => 'ejecutada',
            'usuario_id' => $usuario, 'modo_autorizacion' => 'ninguno', 'motivo' => $motivo,
            'documento_tipo' => $documento ? 'sesion_caja' : 'accion', 'documento_id' => $documento,
            'antes' => $antes === null ? null : json_encode($antes), 'despues' => $despues === null ? null : json_encode($despues),
            'created_at' => $cuando,
        ]);
    }

    private function sembrarVariosDias(Usuario $alvaro): void
    {
        $hace2 = now()->subDays(2)->format('Y-m-d H:i:s');
        $ayer = now()->subDay()->format('Y-m-d H:i:s');

        $this->fila('caja.abrir', $hace2, null, null, ['origen_monto' => 'heredado', 'monto_apertura' => 8719], $alvaro->id, 2);
        $this->fila('usuario.editar', $hace2, 'Creacion de pin para usuario', ['usuario' => 'X'], ['pin_cambiado' => true], $alvaro->id, 3);
        $this->fila('autorizadores.editar', $ayer, null, ['accion' => 'caja.abrir', 'autorizadores' => []], ['accion' => 'caja.abrir', 'autorizadores' => [['id' => 3, 'name' => 'Demo']]], $alvaro->id);
        $this->fila('caja.cerrar', now()->format('Y-m-d H:i:s'), null, null, null, null);
    }

    public function test_cada_rango_responde_con_registros_de_varios_dias(): void
    {
        $alvaro = $this->alvaro();
        $this->actingAs($alvaro);
        $this->sembrarVariosDias($alvaro);

        // 'hoy' solo la fila de hoy; el resto de rangos incluye las anteriores (hace 2 dias cae en el mes salvo el dia 1 o 2).
        $this->assertCount(1, $this->getJson('/panel/api/bitacora?rango=hoy')->assertOk()->json('items'));
        $this->assertGreaterThanOrEqual(1, count($this->getJson('/panel/api/bitacora?rango=semana')->assertOk()->json('items')));
        $this->assertGreaterThanOrEqual(1, count($this->getJson('/panel/api/bitacora?rango=mes')->assertOk()->json('items')));
        $anio = collect($this->getJson('/panel/api/bitacora?rango=anio')->assertOk()->json('items'));
        $this->assertCount(4, $anio);
        // La URL antigua con enie se acepta igual.
        $this->assertCount(4, $this->getJson('/panel/api/bitacora?rango='.rawurlencode('año'))->assertOk()->json('items'));
    }

    public function test_motivo_antes_y_despues_nulos_llegan_como_null_y_los_anidados_se_conservan(): void
    {
        $alvaro = $this->alvaro();
        $this->actingAs($alvaro);
        $this->sembrarVariosDias($alvaro);

        $items = collect($this->getJson('/panel/api/bitacora?rango=anio')->assertOk()->json('items'))->keyBy('accion');

        $cierre = $items['caja.cerrar'];
        $this->assertNull($cierre['motivo']);
        $this->assertNull($cierre['antes']);
        $this->assertNull($cierre['despues']);
        $this->assertNull($cierre['usuario'], 'Una fila sin usuario no debe romper la respuesta.');

        $this->assertNull($items['caja.abrir']['antes']);
        $this->assertSame(8719, $items['caja.abrir']['despues']['monto_apertura']);
        $this->assertSame('Creacion de pin para usuario', $items['usuario.editar']['motivo']);
        $this->assertSame([], $items['autorizadores.editar']['antes']['autorizadores']);
        $this->assertSame(3, $items['autorizadores.editar']['despues']['autorizadores'][0]['id']);
        $this->assertNull($items['autorizadores.editar']['documento_id']);
    }

    public function test_la_pagina_envia_el_codigo_http_y_registra_el_error_en_la_consola(): void
    {
        $this->actingAs($this->alvaro());

        $this->get('/')->assertOk()
            ->assertSee("'No se pudo cargar la bitácora (código ' + r.status + ').'", false)
            ->assertSee("console.error('Bitácora:', e)", false);
    }
}
