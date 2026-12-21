<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase D (D8): autorizadores delegados por acción. `alvaro` siempre autoriza todas las acciones
 * (no se guarda aquí, no se puede quitar); esta tabla lista a quienes él delega, acción por acción.
 * Valor inicial: vacía (solo alvaro). Aditiva e idempotente. La política de cada acción (si exige
 * PIN, si vale el propio) está en config/bitacora.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accion_autorizadores')) {
            return;
        }

        Schema::create('accion_autorizadores', function (Blueprint $table) {
            $table->id();
            $table->string('accion', 60);
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('creado_por')->nullable()->constrained('users');
            $table->timestamps();

            $table->unique(['accion', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accion_autorizadores');
    }
};
