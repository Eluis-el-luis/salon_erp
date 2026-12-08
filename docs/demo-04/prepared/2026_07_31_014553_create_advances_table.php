<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up()
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        Schema::create('advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->date('date');
            // Fecha en la que se dio el adelanto
            $table->decimal('amount', 10, 2);
            // Monto del adelanto
            $table->string('description');
            // Ej: "Adelanto pasaje" 
            $table->timestamps();
        });
    }
};
