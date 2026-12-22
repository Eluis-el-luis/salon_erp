<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 del arqueo (2026-12-22): el desglose del cierre por moneda (apertura, ventas, vueltos, cobros, entradas y
 * salidas por tipo, retenido, esperado, contado y diferencia) se guarda al cerrar para el historial de cierres. Se
 * calcula después del conteo ciego. Aditiva e idempotente; los cierres anteriores quedan con NULL (su desglose sigue en
 * la fila caja.cerrar de la bitácora).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cash_sessions', 'desglose_cierre')) {
            Schema::table('cash_sessions', function (Blueprint $table) {
                $table->json('desglose_cierre')->nullable()->after('costo_promedio_usd_cierre');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cash_sessions', 'desglose_cierre')) {
            Schema::table('cash_sessions', function (Blueprint $table) {
                $table->dropColumn('desglose_cierre');
            });
        }
    }
};
