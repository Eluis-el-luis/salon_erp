<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S4 (SEG-04): quién registró cada marca de asistencia. Aditiva e idempotente;
 * las marcas existentes quedan con NULL (origen desconocido, no se inventa).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendances') && ! Schema::hasColumn('attendances', 'registrado_por')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->foreignId('registrado_por')->nullable()->after('user_id')
                    ->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendances') && Schema::hasColumn('attendances', 'registrado_por')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropConstrainedForeignId('registrado_por');
            });
        }
    }
};
