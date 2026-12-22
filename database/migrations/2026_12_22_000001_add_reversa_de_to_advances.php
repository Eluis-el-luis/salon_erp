<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vincula la reversion de un movimiento de adelanto/credito con su original.
 *
 * Antes la reversion era un movimiento nuevo cuyo unico vinculo era el texto de la descripcion, asi que nada
 * impedia revertir el mismo movimiento dos veces (dos asientos inversos, saldo deudor invertido) ni revertir una
 * reversion. `reversa_de_id` es unico: la base garantiza a lo sumo una reversion por movimiento, aun con dos
 * peticiones simultaneas. Los movimientos existentes quedan en NULL; el controlador tambien reconoce las
 * reversiones antiguas por su descripcion ('REVERSIÓN AUTOMÁTICA MOV. #id').
 *
 * Idempotente: no falla si la columna o el indice ya existen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('advances', 'reversa_de_id')) {
            Schema::table('advances', function (Blueprint $table) {
                $table->unsignedBigInteger('reversa_de_id')->nullable()->after('description');
                $table->unique('reversa_de_id', 'advances_reversa_de_id_unique');
                $table->foreign('reversa_de_id', 'advances_reversa_de_id_foreign')->references('id')->on('advances')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('advances', 'reversa_de_id')) {
            Schema::table('advances', function (Blueprint $table) {
                $table->dropForeign('advances_reversa_de_id_foreign');
                $table->dropUnique('advances_reversa_de_id_unique');
                $table->dropColumn('reversa_de_id');
            });
        }
    }
};
