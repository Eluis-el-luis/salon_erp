<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase D (D1): bitácora central e inmutable de acciones sensibles. Responde quién la pidió y
 * quién dio el PIN, cuándo, en qué pantalla y con qué valores antes y después, y por qué (motivo).
 * Aditiva e idempotente; no toca datos existentes. Se escribe solo por BitacoraService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bitacora_acciones')) {
            return;
        }

        Schema::create('bitacora_acciones', function (Blueprint $table) {
            $table->id();
            $table->string('accion', 60);                       // clave, p. ej. venta.anular
            $table->string('ambito', 12);                       // contable | operativo
            $table->string('resultado', 16)->default('ejecutada'); // ejecutada | pin_fallido
            $table->foreignId('usuario_id')->nullable()->constrained('users'); // quién la pidió
            $table->foreignId('autorizado_por')->nullable()->constrained('users'); // quién dio el PIN
            $table->string('modo_autorizacion', 24)->default('ninguno'); // pin_autorizador | pin_propio | sin_pin_propietario | ninguno
            $table->string('pantalla', 160)->nullable();        // nombre de ruta o ruta
            $table->string('metodo', 10)->nullable();           // verbo HTTP
            $table->string('ruta', 255)->nullable();
            $table->string('documento_tipo', 40)->nullable();
            $table->unsignedBigInteger('documento_id')->nullable();
            $table->text('motivo')->nullable();
            $table->json('antes')->nullable();
            $table->json('despues')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();     // sin updated_at: la fila no se modifica

            $table->index('created_at');
            $table->index(['accion', 'created_at']);
            $table->index(['usuario_id', 'created_at']);
            $table->index(['ambito', 'created_at']);
            $table->index(['documento_tipo', 'documento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora_acciones');
    }
};
