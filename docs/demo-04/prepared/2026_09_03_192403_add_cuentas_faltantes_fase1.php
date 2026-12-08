<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration
{
    public function up(): void
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        // 1. Cuenta de Sueldos y Salarios (Clase 6 / Gastos Operativos)
        $gasto = DB::table('cuentas_contables')->where('codigo', '6')->first();
        // 2. Subcuentas de Caja por divisa (Caja NIO 1.1.1.1 y Caja USD 1.1.1.2)
        $cajaGeneral = DB::table('cuentas_contables')->where('codigo', '1.1.1')->first();
    }
};
