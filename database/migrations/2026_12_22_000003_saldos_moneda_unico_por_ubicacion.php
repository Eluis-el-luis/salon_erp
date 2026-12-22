<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CAJ-08: `saldos_moneda` no tenía índice único. lockForUpdate() no bloquea una fila inexistente, así que dos primeros
 * cobros en USD simultáneos creaban dos filas para la misma ubicación y partían el saldo. Se agrega el índice único
 * (moneda, tipo de ubicación, ubicación). Si ya hay duplicados (también entre el alias heredado App\Models\CashSession y
 * App\Models\SesionCaja), la migración se detiene y los lista: fusionarlos cambia saldos y costo promedio, y lo decide
 * una persona.
 */
return new class extends Migration
{
    private const INDICE = 'saldos_moneda_ubicacion_unica';

    public function up(): void
    {
        $normalizado = "CASE WHEN ubicacion_tipo = 'App\\\\Models\\\\CashSession' THEN 'App\\\\Models\\\\SesionCaja' ELSE ubicacion_tipo END";
        $duplicados = DB::table('saldos_moneda')
            ->select('moneda_id', DB::raw($normalizado.' as tipo'), 'ubicacion_id', DB::raw('GROUP_CONCAT(id ORDER BY id) as ids'))
            ->groupBy('moneda_id', DB::raw($normalizado), 'ubicacion_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicados->isNotEmpty()) {
            $detalle = $duplicados->map(fn ($d) => "moneda {$d->moneda_id}, {$d->tipo} #{$d->ubicacion_id}: filas {$d->ids}")->implode('; ');
            throw new RuntimeException('saldos_moneda tiene ubicaciones duplicadas ('.$detalle.'). Concílielas antes de migrar.');
        }

        Schema::table('saldos_moneda', function (Blueprint $table) {
            $table->unique(['moneda_id', 'ubicacion_tipo', 'ubicacion_id'], self::INDICE);
        });
    }

    public function down(): void
    {
        Schema::table('saldos_moneda', function (Blueprint $table) {
            // MySQL reusa el índice compuesto (empieza por moneda_id) para la FK de moneda_id y descarta el suyo:
            // se le devuelve un índice propio antes de quitar el único.
            $table->index('moneda_id', 'saldos_moneda_moneda_id_foreign');
            $table->dropUnique(self::INDICE);
        });
    }
};
