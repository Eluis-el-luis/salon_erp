<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public $withinTransaction = false;

    private function outsideTransaction(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || DB::transactionLevel() !== 0) throw new RuntimeException('F1b requiere DDL MySQL fuera de transacción.');
    }

    public function up(): void
    {
        $this->outsideTransaction();
        foreach (['sales', 'sale_details', 'items', 'lotes', 'stock_ledger_entries', 'cuentas_contables'] as $table) {
            if (! Schema::hasTable($table)) throw new RuntimeException('Dependencia F1b ausente.');
        }
        if (Schema::hasTable('stock_unit_movements') || Schema::hasTable('stock_unit_lot_allocations')
            || Schema::hasColumn('sales', 'unit_inventory_version') || Schema::hasColumn('sales', 'unit_return_evidence')) throw new RuntimeException('Instalación F1b parcial o ya existente; revisar sin reconstruir.');

        Schema::table('sales', function (Blueprint $t) {
            $t->unsignedTinyInteger('unit_inventory_version')->nullable();
            $t->json('unit_return_evidence')->nullable();
        });
        Schema::table('sale_details', fn (Blueprint $t) => $t->unique(['id', 'sale_id', 'item_id'], 'f1b_detail_identity'));
        if (! Schema::hasIndex('lotes', ['id', 'item_id'], 'unique')) {
            Schema::table('lotes', fn (Blueprint $t) => $t->unique(['id', 'item_id'], 'f1b_lot_identity'));
        }
        Schema::table('stock_ledger_entries', fn (Blueprint $t) => $t->unique(['id', 'item_id', 'referencia_id'], 'f1b_ledger_identity'));
        DB::statement('ALTER TABLE sales ADD CONSTRAINT f1b_sale_version CHECK ((unit_inventory_version IS NULL AND unit_return_evidence IS NULL) OR (unit_inventory_version IS NOT NULL AND unit_inventory_version = 1))');

        Schema::create('stock_unit_movements', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->id();
            $t->unsignedBigInteger('stock_ledger_entry_id')->unique();
            $t->foreignId('sale_id')->constrained('sales')->restrictOnDelete()->restrictOnUpdate();
            $t->unsignedBigInteger('sale_detail_id');
            $t->unsignedBigInteger('item_id');
            $t->bigInteger('quantity_delta');
            $t->decimal('value_delta', 15, 2);
            $t->foreignId('inventory_account_id')->constrained('cuentas_contables')->restrictOnDelete()->restrictOnUpdate();
            $t->unsignedBigInteger('reverses_movement_id')->nullable()->unique();
            $t->unsignedBigInteger('source_detail_guard')->nullable()->storedAs('CASE WHEN reverses_movement_id IS NULL THEN sale_detail_id ELSE NULL END');
            $t->unique('source_detail_guard', 'f1b_one_source_per_detail');
            $t->timestamps();
            $t->unique(['id', 'item_id', 'sale_id', 'sale_detail_id'], 'f1b_movement_identity');
            $t->foreign(['stock_ledger_entry_id', 'item_id', 'sale_id'], 'f1b_movement_ledger_fk')->references(['id', 'item_id', 'referencia_id'])->on('stock_ledger_entries')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['sale_detail_id', 'sale_id', 'item_id'], 'f1b_movement_detail_fk')->references(['id', 'sale_id', 'item_id'])->on('sale_details')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['reverses_movement_id', 'item_id', 'sale_id', 'sale_detail_id'], 'f1b_movement_source_fk')->references(['id', 'item_id', 'sale_id', 'sale_detail_id'])->on('stock_unit_movements')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE stock_unit_movements ADD CONSTRAINT f1b_movement_sign CHECK (ABS(quantity_delta) BETWEEN 1 AND 2147483647 AND ((reverses_movement_id IS NULL AND quantity_delta < 0 AND value_delta <= 0) OR (reverses_movement_id IS NOT NULL AND quantity_delta > 0 AND value_delta >= 0)))');

        Schema::create('stock_unit_lot_allocations', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->id();
            $t->unsignedBigInteger('unit_movement_id');
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('sale_detail_id');
            $t->unsignedBigInteger('item_id');
            $t->unsignedBigInteger('lote_id');
            $t->bigInteger('units_delta');
            $t->unsignedInteger('units_before');
            $t->unsignedInteger('units_after');
            $t->decimal('value_delta', 15, 2);
            $t->unsignedBigInteger('reverses_allocation_id')->nullable()->unique();
            $t->timestamps();
            $t->unique(['unit_movement_id', 'lote_id'], 'f1b_one_allocation_per_lot');
            $t->unique(['id', 'item_id', 'lote_id', 'sale_id', 'sale_detail_id'], 'f1b_allocation_identity');
            $t->foreign(['unit_movement_id', 'item_id', 'sale_id', 'sale_detail_id'], 'f1b_allocation_movement_fk')->references(['id', 'item_id', 'sale_id', 'sale_detail_id'])->on('stock_unit_movements')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['lote_id', 'item_id'], 'f1b_allocation_lot_fk')->references(['id', 'item_id'])->on('lotes')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['reverses_allocation_id', 'item_id', 'lote_id', 'sale_id', 'sale_detail_id'], 'f1b_allocation_source_fk')->references(['id', 'item_id', 'lote_id', 'sale_id', 'sale_detail_id'])->on('stock_unit_lot_allocations')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE stock_unit_lot_allocations ADD CONSTRAINT f1b_allocation_sign CHECK (ABS(units_delta) BETWEEN 1 AND 2147483647 AND units_before <= 2147483647 AND units_after <= 2147483647 AND units_delta = CAST(units_after AS SIGNED) - CAST(units_before AS SIGNED) AND ((reverses_allocation_id IS NULL AND units_delta < 0 AND value_delta <= 0) OR (reverses_allocation_id IS NOT NULL AND units_delta > 0 AND value_delta >= 0)))');
    }

    public function down(): void
    {
        $this->outsideTransaction();
        if (DB::table('stock_unit_movements')->exists() || DB::table('stock_unit_lot_allocations')->exists()
            || DB::table('sales')->whereNotNull('unit_inventory_version')->exists() || DB::table('sales')->whereNotNull('unit_return_evidence')->exists()) throw new RuntimeException('F1b en uso: cerrar capacidad y conservar historia; no se elimina evidencia.');
        Schema::drop('stock_unit_lot_allocations');
        Schema::drop('stock_unit_movements');
        DB::statement('ALTER TABLE sales DROP CHECK f1b_sale_version');
        Schema::table('stock_ledger_entries', fn (Blueprint $t) => $t->dropUnique('f1b_ledger_identity'));
        if (Schema::hasIndex('lotes', 'f1b_lot_identity')) Schema::table('lotes', fn (Blueprint $t) => $t->dropUnique('f1b_lot_identity'));
        Schema::table('sale_details', fn (Blueprint $t) => $t->dropUnique('f1b_detail_identity'));
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn(['unit_inventory_version', 'unit_return_evidence']));
    }
};
