<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LuckyDrawWinner extends Model {protected $guarded=[];protected $casts=['prize_trx'=>'decimal:8'];public function ticket(){return $this->belongsTo(LuckyDrawTicket::class,'lucky_draw_ticket_id');}public function user(){return $this->belongsTo(User::class);}}
