<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CashDemoOperation extends Model
{
    protected $table='cash_demo_operations';
    protected $guarded=['*'];
    protected $casts=['result'=>'array','postconditions'=>'array'];
}
