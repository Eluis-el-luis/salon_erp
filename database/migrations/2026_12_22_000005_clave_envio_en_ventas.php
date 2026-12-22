<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 del arqueo (2026-12-22): el doble envío del POS creaba dos ventas idénticas (sesión #10 de salon_erp, ventas
 * #6 y #7). El POS manda ahora una clave de envío por cobro; el índice único impide que dos peticiones con la misma
 * clave creen dos ventas aunque lleguen a la vez. Aditiva e idempotente; las ventas existentes quedan con NULL (un
 * índice único admite varios NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sales', 'clave_envio')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->string('clave_envio', 36)->nullable()->after('payload_aprobacion');
                $table->unique('clave_envio', 'sales_clave_envio_unica');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales', 'clave_envio')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropUnique('sales_clave_envio_unica');
                $table->dropColumn('clave_envio');
            });
        }
    }
};
