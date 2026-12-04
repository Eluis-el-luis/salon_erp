<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnitStockAllocation extends Model
{
    protected $table = 'stock_unit_lot_allocations';
    protected $fillable = ['unit_movement_id', 'sale_id', 'sale_detail_id', 'item_id', 'lote_id', 'units_before', 'units_after', 'units_delta', 'value_delta', 'reverses_allocation_id'];

    public function movement() { return $this->belongsTo(UnitStockMovement::class, 'unit_movement_id'); }
    public function lot() { return $this->belongsTo(Lote::class, 'lote_id'); }
}
