<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            // El empleado que atenderá
            $table->foreignId('service_id')->constrained('items');
            // El servicio principal (Corte, Tinte, etc.)
            $table->dateTime('appointment_date');
            // Fecha y hora de la cita
            $table->integer('duration_minutes')->default(30);
            // Para bloquear el espacio en la agenda
            $table->enum('status', ['pendiente', 'completada', 'cancelada', 'no_asistio'])->default('pendiente');
            $table->text('notes')->nullable();
            // Requerimientos especiales del cliente
            $table->timestamps();
        });
    }
};
