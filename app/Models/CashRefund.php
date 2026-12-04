<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashRefund extends Model
{
    protected $table = 'cash_refunds';
    protected $fillable = ['operation_id', 'fingerprint', 'sale_id', 'cash_session_id', 'amount', 'currency', 'actor_id', 'supervisor_id',
        'reference', 'reason', 'income_reversal_id', 'state', 'fund_delta', 'disbursed_at', 'delivery_evidence'];
    protected $casts = ['delivery_evidence' => 'array'];
    public function payments() { return $this->hasMany(CashRefundPayment::class, 'refund_id'); }
}
