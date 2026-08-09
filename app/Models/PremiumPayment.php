<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;use Illuminate\Database\Eloquent\Relations\BelongsTo;
class PremiumPayment extends Model {protected $guarded=[];protected $casts=['price_usd'=>'decimal:2','pay_amount'=>'decimal:18','expires_at'=>'datetime','paid_at'=>'datetime','metadata'=>'array'];public function user():BelongsTo{return $this->belongsTo(User::class);}}
