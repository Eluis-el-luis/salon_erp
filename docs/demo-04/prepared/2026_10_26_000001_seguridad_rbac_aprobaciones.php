<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    /**
     * GOBERNANZA Y SEGURIDAD (octubre 2026):
     *
     * 1. PIN DE SUPERVISOR (doble confirmación): users.pin_seguridad guarda el
     *    PIN (4-6 dígitos, SIEMPRE hasheado con Hash::make()) que la
     *    administración define al crear o editar el perfil. Se exige para
     *    acciones críticas: abrir/cerrar arqueo, salidas de caja chica,
     *    anulaciones y aprobaciones de transacciones retenidas.
     *
     * 2. ROL SUPREMO "ÁLVARO": propietario con privilegios absolutos (bypass
     *    global en RoleMiddleware). El enum de users.role se amplía y el
     *    usuario propietario (admin@salon.com) migra a 'alvaro'.
     *
     * 3. FLUJO DE PRE-APROBACIÓN: los estados 'pendiente_aprobacion' retienen
     *    transacciones sensibles SIN contabilizar ni mover inventario. Campos
     *    de auditoría (aprobada_por / aprobada_at) y el payload del libro de
     *    pagos (sales.payload_aprobacion) permiten ejecutar el asiento al
     *    aprobar.
     */
    public function up(): void
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        // ---------------------------------------------------------------
        // 1. PIN DE SUPERVISOR
        // ---------------------------------------------------------------
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'pin_seguridad')) {
                $table->string('pin_seguridad')->nullable()->after('password');
            }
        });
        // ---------------------------------------------------------------
        // 2. ROL SUPREMO 'ALVARO'
        // ---------------------------------------------------------------
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('alvaro','admin','estilista','recepcion','contador') NOT NULL DEFAULT 'estilista'");
        $rolAlvaroId = null;
        // ---------------------------------------------------------------
        // 3. ESTADO DE PRE-APROBACIÓN EN VENTAS
        // ---------------------------------------------------------------
        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'aprobada_at')) {
                $table->timestamp('aprobada_at')->nullable()->after('motivo_anulacion');
            }
            if (!Schema::hasColumn('sales', 'aprobada_por')) {
                $table->foreignId('aprobada_por')->nullable()->after('aprobada_at')->constrained('users');
            }
            if (!Schema::hasColumn('sales', 'payload_aprobacion')) {
                // Libro de pagos original (JSON) que se ejecuta al aprobar
                $table->json('payload_aprobacion')->nullable()->after('aprobada_por');
            }
        });
        // ---------------------------------------------------------------
        // 4. ESTADO DE PRE-APROBACIÓN EN COMPRAS
        // ---------------------------------------------------------------
        DB::statement("ALTER TABLE purchase_invoices MODIFY estado ENUM('pendiente_aprobacion','registrada','anulada') NOT NULL DEFAULT 'registrada'");
        Schema::table('purchase_invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_invoices', 'aprobada_at')) {
                $table->timestamp('aprobada_at')->nullable()->after('estado');
            }
            if (!Schema::hasColumn('purchase_invoices', 'aprobada_por')) {
                $table->foreignId('aprobada_por')->nullable()->after('aprobada_at')->constrained('users');
            }
        });
    }
};
