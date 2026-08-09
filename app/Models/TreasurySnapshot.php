<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TreasurySnapshot extends Model { protected $guarded=[]; protected $casts=['balance_sun'=>'integer','signer_healthy'=>'boolean','refreshed_at'=>'datetime','failed_at'=>'datetime']; }
