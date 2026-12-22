<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una sola sesión de caja abierta por usuario, garantizada en la base (hallazgo de la doble apertura, 2026-12-22).
 * Columna generada `abierta_user_id` (user_id mientras la sesión está abierta; NULL al cerrarla) con índice único:
 * el mismo patrón que `f1c_open_owner`, pero para todas las sesiones. Si ya hay dos abiertas del mismo usuario, la
 * migración se detiene y las lista: no cierra ni fusiona nada por su cuenta.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicadas = DB::table('cash_sessions')
            ->where('estado', 'abierta')
            ->select('user_id', DB::raw('GROUP_CONCAT(id ORDER BY id) as ids'), DB::raw('COUNT(*) as abiertas'))
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicadas->isNotEmpty()) {
            $detalle = $duplicadas->map(fn ($d) => "usuario {$d->user_id}: sesiones {$d->ids}")->implode('; ');
            throw new RuntimeException('Hay usuarios con más de una caja abierta ('.$detalle.'). Ciérrelas antes de migrar.');
        }

        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('abierta_user_id')->nullable()
                ->storedAs("CASE WHEN estado = 'abierta' THEN user_id ELSE NULL END");
            $table->unique('abierta_user_id', 'cash_sessions_una_abierta_por_usuario');
        });
    }

    public function down(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->dropUnique('cash_sessions_una_abierta_por_usuario');
            $table->dropColumn('abierta_user_id');
        });
    }
};
