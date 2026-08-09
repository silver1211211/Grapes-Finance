<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportConversation extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_id',
        'username',
        'first_name',
        'last_name',
        'status',
        'support_banned',
        'unread_admin_count',
        'unread_user_count',
        'last_message',
        'last_message_at',
        'last_admin_reply_at',
        'last_user_message_at',
    ];

    protected $casts = [
        'last_message_at'      => 'datetime',
        'last_admin_reply_at'  => 'datetime',
        'last_user_message_at' => 'datetime',
        'support_banned'       => 'boolean',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
