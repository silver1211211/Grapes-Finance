<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_blockchain_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('txid', 64)->unique();
            $table->unsignedBigInteger('block_number')->index();
            $table->decimal('amount', 20, 6)->index();
            $table->string('from_address', 64);
            $table->string('to_address', 64);
            $table->string('consumed_for', 16)->nullable()->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('demo_activity_logs', function (Blueprint $table) {
            $table->string('blockchain_txid', 64)->nullable()->index();
            $table->string('blockchain_from_address', 64)->nullable();
            $table->string('blockchain_to_address', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('demo_activity_logs', function (Blueprint $table) {
            $table->dropColumn(['blockchain_txid', 'blockchain_from_address', 'blockchain_to_address']);
        });
        Schema::dropIfExists('demo_blockchain_transfers');
    }
};
