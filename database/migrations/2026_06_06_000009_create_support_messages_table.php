<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->foreign('conversation_id')->references('id')->on('support_conversations')->onDelete('cascade');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('telegram_id', 50)->nullable();
            $table->enum('sender_type', ['user', 'admin']);
            $table->string('sender_telegram_id', 50)->nullable();
            $table->text('message');
            $table->integer('telegram_message_id')->nullable();
            $table->integer('admin_notification_message_id')->nullable();
            $table->integer('reply_to_message_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->boolean('is_deleted_from_chat')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
    }
};
