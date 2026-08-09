<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type');                              // deposit / withdrawal
            $table->string('fake_grapes_id')->nullable();
            $table->string('fake_referral_link')->nullable();
            $table->decimal('amount', 20, 8)->default(0);
            $table->decimal('usd_amount', 20, 2)->default(0);
            $table->string('currency')->default('TRX');
            $table->string('duration_text')->nullable();
            $table->string('channel');
            $table->string('telegram_message_id')->nullable();
            $table->string('status')->default('sent');           // sent / failed
            $table->text('error_message')->nullable();
            $table->string('sent_by')->default('auto');          // auto / manual
            $table->timestamps();

            $table->index(['sent_by', 'created_at']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_activity_logs');
    }
};
