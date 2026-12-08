<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        Schema::create('monedas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 3)->unique();
            // Ej. NIO, USD
            $table->string('nombre');
            $table->boolean('es_base')->default(false);
            // Determina la moneda principal del sistema
            $table->timestamps();
        });
    }
};
