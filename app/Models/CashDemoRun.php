<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CashDemoRun extends Model
{
    protected $table='cash_demo_runs';
    protected $guarded=['*'];
    protected $casts=['close_result'=>'array'];
}
