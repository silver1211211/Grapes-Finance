<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WithdrawalBatch extends Model { protected $guarded=[]; protected $casts=['total_payout_sun'=>'integer']; }
