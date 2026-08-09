<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('daily_quest_events')) {
            return;
        }

        Schema::create('daily_quest_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('telegram_id', 50);
            $table->string('quest_key', 80);
            $table->string('event_reference', 250);
            $table->date('quest_date');
            $table->unsignedSmallInteger('amount')->default(1);
            $table->json('metadata')->nullable();
            $table->timestamps();

            // Prevent the same event being counted twice for the same quest
            $table->unique(['user_id', 'quest_key', 'event_reference'], 'uq_quest_event_ref');
            $table->index(['user_id', 'quest_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_quest_events');
    }
};
