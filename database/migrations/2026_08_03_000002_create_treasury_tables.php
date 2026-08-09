<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up(): void {
  Schema::create('withdrawal_batches', function(Blueprint $t){$t->id();$t->uuid('reference')->unique();$t->string('source',32);$t->string('admin_identifier')->nullable();$t->unsignedInteger('total_items');$t->unsignedBigInteger('total_payout_sun');$t->string('status',32)->default('queued');$t->timestamps();});
  Schema::create('withdrawal_payout_audits', function(Blueprint $t){$t->id();$t->foreignId('withdrawal_id')->nullable()->index();$t->foreignId('withdrawal_batch_id')->nullable()->index();$t->string('event',64);$t->string('actor_type',32);$t->string('actor_identifier')->nullable();$t->json('context')->nullable();$t->timestamps();});
  Schema::create('treasury_snapshots', function(Blueprint $t){$t->id();$t->string('network',32);$t->string('address');$t->unsignedBigInteger('balance_sun')->nullable();$t->boolean('signer_healthy')->default(false);$t->timestamp('refreshed_at')->nullable();$t->timestamp('failed_at')->nullable();$t->string('safe_error',500)->nullable();$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('treasury_snapshots');Schema::dropIfExists('withdrawal_payout_audits');Schema::dropIfExists('withdrawal_batches');}
};
