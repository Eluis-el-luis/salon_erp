<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    /**
     * Agregar campo is_system_account para proteger cuentas críticas del sistema.
     * Las cuentas del sistema no se pueden borrar ni cambiar de código, solo nombre.
     */
    public function up(): void
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        if (!Schema::hasColumn('cuentas_contables', 'is_system_account')) {
            Schema::table('cuentas_contables', function (Blueprint $table) {
                $table->boolean('is_system_account')->default(false)->after('activa');
            });
        }
    }
};
