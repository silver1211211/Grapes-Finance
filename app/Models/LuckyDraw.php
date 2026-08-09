<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LuckyDraw extends Model {protected $guarded=[];protected $casts=['starts_at'=>'datetime','ends_at'=>'datetime','settled_at'=>'datetime','has_rollover'=>'boolean'];public function tickets(){return $this->hasMany(LuckyDrawTicket::class);}public function winners(){return $this->hasMany(LuckyDrawWinner::class)->orderBy('position');}}
