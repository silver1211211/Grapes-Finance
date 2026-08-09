<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LuckyDrawTicket extends Model {protected $guarded=[];protected $casts=['rolled_over'=>'boolean'];public function draw(){return $this->belongsTo(LuckyDraw::class,'lucky_draw_id');}public function user(){return $this->belongsTo(User::class);}}
