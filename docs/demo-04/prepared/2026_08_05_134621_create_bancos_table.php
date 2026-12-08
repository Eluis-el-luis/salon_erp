<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        Schema::create('bancos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique();
            // Ej: BAC, LAFISE
            $table->string('nombre');
            // Ej: BAC Credomatic, Banco Lafise Bancentro
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }
};
