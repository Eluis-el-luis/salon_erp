<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
return new class extends Migration
{
    public $withinTransaction = false;
    public function up(): void
    {
        \SalonDemo\SchemaInstallGuard::assertTarget();
        if (DB::getDriverName() !== 'mysql' || DB::transactionLevel() !== 0) {
            throw new RuntimeException('F1c requiere instalación MySQL aditiva revisada fuera de transacción.');
        }
        foreach (['cash_refunds', 'cash_refund_payments'] as $t) {
            if (Schema::hasTable($t)) {
                throw new RuntimeException('Instalación parcial F1c; no se reconstruye.');
            }
        }
        foreach (['sales' => ['cash_refund_version', 'refund_cash_session_id'], 'pagos' => ['cash_session_id'], 'cash_sessions' => ['cash_refund_version', 'fund_evidence', 'f1c_open_owner']] as $t => $columns) {
            foreach ($columns as $c) {
                if (Schema::hasColumn($t, $c)) {
                    throw new RuntimeException('Instalación parcial F1c; no se repite.');
                }
            }
        }
        foreach (['sales', 'pagos', 'cash_sessions', 'users', 'asientos_contables', 'stock_unit_movements', 'stock_unit_lot_allocations'] as $t) {
            if (!Schema::hasTable($t)) {
                throw new RuntimeException('Dependencia prospectiva ausente.');
            }
        }
        foreach (['unit_inventory_version', 'unit_return_evidence'] as $c) {
            if (!Schema::hasColumn('sales', $c)) {
                throw new RuntimeException('Contrato F1b no instalado.');
            }
        }
        Schema::table('cash_sessions', function (Blueprint $t) {
            $t->unsignedTinyInteger('cash_refund_version')->nullable();
            $t->json('fund_evidence')->nullable();
        });
        Schema::table('cash_sessions', function (Blueprint $t) {
            $t->unsignedBigInteger('f1c_open_owner')->nullable()->storedAs("CASE WHEN cash_refund_version = 1 AND estado = 'abierta' THEN user_id ELSE NULL END")->unique();
        });
        Schema::table('sales', function (Blueprint $t) {
            $t->unsignedTinyInteger('cash_refund_version')->nullable();
            $t->foreignId('refund_cash_session_id')->nullable()->constrained('cash_sessions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('pagos', function (Blueprint $t) {
            $t->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->restrictOnDelete()->restrictOnUpdate();
            $t->unique(['id', 'venta_id', 'cash_session_id'], 'f1c_payment_identity');
        });
        Schema::table('sales', fn(Blueprint $t) => $t->unique(['id', 'refund_cash_session_id'], 'f1c_sale_fund_identity'));
        Schema::table('asientos_contables', fn(Blueprint $t) => $t->unique(['id', 'referencia_id'], 'f1c_income_identity'));
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT f1c_session_contract CHECK ((cash_refund_version IS NULL AND fund_evidence IS NULL) OR (cash_refund_version = 1 AND cash_refund_version IS NOT NULL AND fund_evidence IS NOT NULL))');
        DB::statement('ALTER TABLE sales ADD CONSTRAINT f1c_sale_contract CHECK ((cash_refund_version IS NULL AND refund_cash_session_id IS NULL) OR (cash_refund_version IS NOT NULL AND cash_refund_version = 1 AND unit_inventory_version = 1 AND unit_inventory_version IS NOT NULL AND refund_cash_session_id IS NOT NULL))');
        Schema::create('cash_refunds', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->id();
            $t->uuid('operation_id')->unique();
            $t->char('fingerprint', 64);
            $t->unsignedBigInteger('sale_id')->unique();
            $t->foreignId('cash_session_id')->constrained('cash_sessions')->restrictOnDelete()->restrictOnUpdate();
            $t->decimal('amount', 15, 2);
            $t->char('currency', 3);
            $t->decimal('fund_delta', 15, 2)->nullable();
            $t->string('state', 16);
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $t->foreignId('supervisor_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $t->string('reference', 160);
            $t->string('reason', 255);
            $t->unsignedBigInteger('income_reversal_id')->unique();
            $t->timestamp('disbursed_at')->nullable();
            $t->json('delivery_evidence')->nullable();
            $t->timestamps();
            $t->unique(['id', 'sale_id', 'cash_session_id'], 'f1c_refund_identity');
            $t->foreign(['sale_id', 'cash_session_id'], 'f1c_sale_fund_fk')->references(['id', 'refund_cash_session_id'])->on('sales')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['income_reversal_id', 'sale_id'], 'f1c_income_reversal_fk')->references(['id', 'referencia_id'])->on('asientos_contables')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE cash_refunds ADD CONSTRAINT f1c_refund_contract CHECK (amount > 0 AND currency = 'nio' AND ((state = 'prepared' AND fund_delta IS NULL AND disbursed_at IS NULL AND delivery_evidence IS NULL) OR (state = 'recorded' AND fund_delta IS NOT NULL AND fund_delta = -amount AND disbursed_at IS NOT NULL AND delivery_evidence IS NOT NULL)))");
        Schema::create('cash_refund_payments', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->id();
            $t->unsignedBigInteger('refund_id');
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('cash_session_id');
            $t->unsignedBigInteger('payment_id')->unique();
            $t->decimal('original_delta', 15, 2);
            $t->timestamps();
            $t->foreign(['refund_id', 'sale_id', 'cash_session_id'], 'f1c_refund_payment_fk')->references(['id', 'sale_id', 'cash_session_id'])->on('cash_refunds')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['payment_id', 'sale_id', 'cash_session_id'], 'f1c_original_payment_fk')->references(['id', 'venta_id', 'cash_session_id'])->on('pagos')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE cash_refund_payments ADD CONSTRAINT f1c_payment_delta CHECK (original_delta <> 0)');
    }
};
