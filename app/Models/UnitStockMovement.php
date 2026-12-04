<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnitStockMovement extends Model
{
    protected $table = 'stock_unit_movements';
    protected $fillable = ['stock_ledger_entry_id', 'sale_id', 'sale_detail_id', 'item_id', 'quantity_delta', 'value_delta', 'inventory_account_id', 'reverses_movement_id'];

    public function allocations() { return $this->hasMany(UnitStockAllocation::class, 'unit_movement_id')->orderBy('id'); }
    public function ledger() { return $this->belongsTo(StockLedger::class, 'stock_ledger_entry_id'); }
    public function detail() { return $this->belongsTo(DetalleVenta::class, 'sale_detail_id'); }
}
