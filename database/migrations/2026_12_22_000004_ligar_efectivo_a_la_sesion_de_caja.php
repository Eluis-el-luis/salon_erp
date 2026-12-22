<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Arqueo y salidas de fondos (plan aprobado el 2026-12-22): todo movimiento de efectivo queda ligado a una sesión de caja.
 *
 *  - movimientos_caja: entradas y salidas de efectivo sin tabla propia que las ligue a la sesión (gastos, compras al
 *    contado, abonos, retiros, adelantos, nómina, devoluciones, diferencias de apertura...). Inmutable: una corrección es
 *    un movimiento inverso vinculado (revierte_id, único).
 *  - pagos.sesion_caja_id y sales.sesion_caja_id: la sesión donde entró el efectivo del cobro y la de la venta retenida.
 *    Nombres propios para no chocar con pagos.cash_session_id de la migración F1c (2026_12_04_000001).
 *  - cash_sessions: conteo en NIO y USD al abrir y al cerrar, herencia única de un cierre, efectivo retenido, primer
 *    conteo (reconteo autorizado) y versión del cálculo (1 = sesiones anteriores a este cambio, 2 = cálculo nuevo).
 *  - retiros_propietario: tasa oficial y monto en NIO del retiro en USD (los retiros anteriores quedan en NULL).
 *
 * Solo agrega; no rellena datos históricos: las sesiones existentes quedan con calculo_version = 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_caja_id')->constrained('cash_sessions')->restrictOnDelete();
            $table->string('moneda', 3);
            $table->string('sentido', 7);
            $table->decimal('monto', 15, 2);
            $table->decimal('tasa', 15, 6)->nullable();
            $table->string('tipo', 40);
            $table->string('documento_tipo', 60)->nullable();
            $table->unsignedBigInteger('documento_id')->nullable();
            $table->foreignId('asiento_contable_id')->nullable()->constrained('asientos_contables')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('revierte_id')->nullable()->unique()->constrained('movimientos_caja')->restrictOnDelete();
            $table->string('descripcion')->nullable();
            $table->timestamp('fecha')->useCurrent();
            $table->timestamps();

            $table->index(['sesion_caja_id', 'moneda']);
            $table->index(['documento_tipo', 'documento_id']);
        });
        DB::statement("ALTER TABLE movimientos_caja ADD CONSTRAINT movimientos_caja_valores CHECK (monto > 0 AND moneda IN ('NIO','USD') AND sentido IN ('entrada','salida'))");

        Schema::table('pagos', function (Blueprint $table) {
            $table->foreignId('sesion_caja_id')->nullable()->constrained('cash_sessions')->restrictOnDelete();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('sesion_caja_id')->nullable()->constrained('cash_sessions')->restrictOnDelete();
        });

        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->unsignedTinyInteger('calculo_version')->default(1);

            // Apertura contada (NIO y USD) frente a lo heredado del último cierre; un cierre se hereda una sola vez.
            $table->decimal('monto_apertura_usd', 15, 2)->default(0);
            $table->foreignId('hereda_de_sesion_id')->nullable()->unique()->constrained('cash_sessions')->restrictOnDelete();
            $table->decimal('monto_apertura_heredado', 10, 2)->nullable();
            $table->decimal('monto_apertura_usd_heredado', 15, 2)->nullable();
            $table->decimal('costo_promedio_usd_heredado', 15, 6)->nullable();
            $table->decimal('diferencia_apertura', 10, 2)->nullable();
            $table->decimal('diferencia_apertura_usd', 15, 2)->nullable();

            // Cierre: USD por separado, efectivo de ventas retenidas en línea aparte y primer conteo congelado.
            $table->decimal('monto_teorico_usd', 15, 2)->nullable();
            $table->decimal('monto_fisico_usd', 15, 2)->nullable();
            $table->decimal('diferencia_usd', 15, 2)->nullable();
            $table->decimal('monto_retenido', 10, 2)->nullable();
            $table->decimal('monto_retenido_usd', 15, 2)->nullable();
            $table->decimal('conteo_inicial', 10, 2)->nullable();
            $table->decimal('conteo_inicial_usd', 15, 2)->nullable();
            $table->timestamp('conteo_inicial_at')->nullable();
            $table->foreignId('reconteo_autorizado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('costo_promedio_usd_cierre', 15, 6)->nullable();
        });
        // Las sesiones existentes quedan en la versión 1 (cálculo anterior); las nuevas nacen en la 2.
        DB::statement('ALTER TABLE cash_sessions ALTER calculo_version SET DEFAULT 2');

        Schema::table('retiros_propietario', function (Blueprint $table) {
            $table->decimal('tasa_oficial', 15, 6)->nullable();
            $table->decimal('monto_nio', 15, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('retiros_propietario', function (Blueprint $table) {
            $table->dropColumn(['tasa_oficial', 'monto_nio']);
        });

        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->dropForeign(['hereda_de_sesion_id']);
            $table->dropUnique(['hereda_de_sesion_id']);
            $table->dropForeign(['reconteo_autorizado_por']);
            $table->dropColumn([
                'calculo_version', 'monto_apertura_usd', 'hereda_de_sesion_id', 'monto_apertura_heredado',
                'monto_apertura_usd_heredado', 'costo_promedio_usd_heredado', 'diferencia_apertura', 'diferencia_apertura_usd',
                'monto_teorico_usd', 'monto_fisico_usd', 'diferencia_usd', 'monto_retenido', 'monto_retenido_usd',
                'conteo_inicial', 'conteo_inicial_usd', 'conteo_inicial_at', 'reconteo_autorizado_por', 'costo_promedio_usd_cierre',
            ]);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sesion_caja_id');
        });

        Schema::table('pagos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sesion_caja_id');
        });

        Schema::dropIfExists('movimientos_caja');
    }
};
