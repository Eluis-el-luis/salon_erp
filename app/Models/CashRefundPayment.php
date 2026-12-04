<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashRefundPayment extends Model
{
    protected $table = 'cash_refund_payments';
    protected $fillable = ['refund_id', 'sale_id', 'cash_session_id', 'payment_id', 'original_delta'];
}
