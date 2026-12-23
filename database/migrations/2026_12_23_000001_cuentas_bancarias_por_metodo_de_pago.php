<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2a (2026-12-23): cada cobro con tarjeta o transferencia entra a una cuenta bancaria REAL.
 *
 *  - metodo_pago_cuentas: método de pago + moneda -> cuenta bancaria. Configurable por Álvaro; sin fila no hay cobro
 *    con ese método y moneda (nunca se usa otra cuenta por defecto). No se siembra aquí: lo hace
 *    MetodoPagoCuentasSeeder, a pedido, solo cuando la cuenta del banco y la moneda es única.
 *  - pagos.cuenta_bancaria_id: la cuenta bancaria que recibió la línea del libro de pagos (las líneas en efectivo y las
 *    anteriores a este cambio quedan en NULL).
 *
 * Solo agrega; no rellena datos históricos. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('metodo_pago_cuentas')) {
            Schema::create('metodo_pago_cuentas', function (Blueprint $table) {
                $table->id();
                $table->string('metodo', 20);
                $table->string('moneda', 3);
                $table->foreignId('cuenta_bancaria_id')->constrained('cuentas_bancarias')->restrictOnDelete();
                $table->foreignId('actualizado_por')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamps();

                $table->unique(['metodo', 'moneda']);
            });
        }

        if (! Schema::hasColumn('pagos', 'cuenta_bancaria_id')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->foreignId('cuenta_bancaria_id')->nullable()->constrained('cuentas_bancarias')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pagos', 'cuenta_bancaria_id')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->dropConstrainedForeignId('cuenta_bancaria_id');
            });
        }

        Schema::dropIfExists('metodo_pago_cuentas');
    }
};
