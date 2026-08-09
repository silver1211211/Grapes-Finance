<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportMessage extends Model
{
    protected $fillable = [
        'conversation_id',
        'user_id',
        'telegram_id',
        'sender_type',
        'sender_telegram_id',
        'message',
        'media_type',
        'file_id',
        'telegram_message_id',
        'admin_notification_message_id',
        'reply_to_message_id',
        'is_read',
        'is_deleted_from_chat',
    ];

    protected $casts = [
        'telegram_message_id'           => 'integer',
        'admin_notification_message_id' => 'integer',
        'is_read'                       => 'boolean',
        'is_deleted_from_chat'          => 'boolean',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }
}
