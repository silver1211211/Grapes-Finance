<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;
class InvestmentBoostReferral extends Model {protected $guarded=[];protected $casts=['applied_at'=>'datetime'];public function investment(){return $this->belongsTo(Investment::class);}public function referrer(){return $this->belongsTo(User::class,'referrer_id');}public function referredUser(){return $this->belongsTo(User::class,'referred_user_id');}}
