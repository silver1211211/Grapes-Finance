<?php

namespace App\Services;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class SupportService
{
    public function __construct(
        private TelegramService $telegram,
        private SettingsService $settings,
    ) {}

    /**
     * Find or create a conversation for the given user.
     */
    public function getOrCreateConversation(User $user): SupportConversation
    {
        return SupportConversation::firstOrCreate(
            ['user_id' => $user->id],
            [
                'telegram_id' => (string) $user->telegram_id,
                'username'    => $user->username,
                'first_name'  => $user->first_name,
                'last_name'   => $user->last_name,
                'status'      => 'open',
            ]
        );
    }

    /**
     * Save a user message, increment unread_admin_count, update conversation timestamps.
     */
    public function saveUserMessage(User $user, string $message, ?int $telegramMessageId = null): SupportMessage
    {
        $conversation = $this->getOrCreateConversation($user);

        // Reopen if closed
        if ($conversation->status === 'closed') {
            $conversation->status = 'open';
        }

        $supportMessage = SupportMessage::create([
            'conversation_id'    => $conversation->id,
            'user_id'            => $user->id,
            'telegram_id'        => (string) $user->telegram_id,
            'sender_type'        => 'user',
            'sender_telegram_id' => (string) $user->telegram_id,
            'message'            => $message,
            'telegram_message_id'=> $telegramMessageId,
            'is_read'            => false,
        ]);

        $now = now();
        $conversation->unread_admin_count  += 1;
        $conversation->last_message        = $message;
        $conversation->last_message_at     = $now;
        $conversation->last_user_message_at= $now;
        // Keep user info in sync
        $conversation->username   = $user->username;
        $conversation->first_name = $user->first_name;
        $conversation->last_name  = $user->last_name;
        $conversation->save();

        return $supportMessage;
    }

    /**
     * Send admin notification to support_admin_telegram_id.
     */
    public function notifyAdmin(SupportConversation $conversation, SupportMessage $message): void
    {
        $adminId = $this->settings->get('support_admin_telegram_id', '');

        if (empty($adminId)) {
            return;
        }

        $firstName  = htmlspecialchars($conversation->first_name ?? '', ENT_XML1);
        $username   = htmlspecialchars($conversation->username ?? '', ENT_XML1);
        $telegramId = htmlspecialchars($conversation->telegram_id, ENT_XML1);

        $userLine = $firstName;
        if ($username) {
            $userLine .= " @{$username}";
        }
        if ($conversation->user?->isPremium()) {
            $userLine = "⭐ <b>PREMIUM SUPPORT • 1 HOUR PRIORITY</b> 🛡\n" . $userLine;
        }

        $keyboard = [
            'inline_keyboard' => [[
                ['text' => '💬 Reply User', 'callback_data' => "support_reply_user:{$conversation->id}"],
            ]],
        ];

        $response = null;

        if ($message->media_type && $message->telegram_message_id) {
            // Copy the media to admin's chat with a notification caption
            $header = "❓ <b>New Support Message</b>\n"
                . "👤 <b>User:</b> {$userLine}\n"
                . "🆔 <b>ID:</b> <code>{$telegramId}</code>";

            if ($message->message) {
                $header .= "\n\n" . htmlspecialchars($message->message, ENT_XML1);
            }

            $response = $this->telegram->copyMessage($adminId, $conversation->telegram_id, $message->telegram_message_id, [
                'caption'      => $header,
                'parse_mode'   => 'HTML',
                'reply_markup' => $keyboard,
            ]);

            // Fallback: text notification + forward if copyMessage fails
            if (!$response || !($response['ok'] ?? false)) {
                $msgText = "❓ <b>New Support Message</b>\n"
                    . "👤 <b>User:</b> {$userLine}\n"
                    . "🆔 <b>ID:</b> <code>{$telegramId}</code>\n"
                    . "📎 <b>[" . ucfirst($message->media_type) . "]</b>"
                    . ($message->message ? "\n" . htmlspecialchars($message->message, ENT_XML1) : '');

                $response = $this->telegram->sendMessage($adminId, $msgText, ['reply_markup' => $keyboard]);
                $this->telegram->forwardMessage($adminId, $conversation->telegram_id, $message->telegram_message_id);
            }
        } else {
            $msgText = "❓ <b>New Support Message</b>\n"
                . "👤 <b>User:</b> {$userLine}\n"
                . "🆔 <b>ID:</b> <code>{$telegramId}</code>\n\n"
                . htmlspecialchars($message->message ?? '', ENT_XML1);

            $response = $this->telegram->sendMessage($adminId, $msgText, ['reply_markup' => $keyboard]);
        }

        if ($response && ($response['ok'] ?? false)) {
            $msgId = $response['result']['message_id'] ?? null;
            if ($msgId) {
                $message->admin_notification_message_id = (int) $msgId;
                $message->save();
            }
        }
    }

    /**
     * Delete all pending admin notification messages from Telegram for a conversation.
     */
    public function deleteAdminNotifications(SupportConversation $conversation): void
    {
        $adminId = $this->settings->get('support_admin_telegram_id', '');
        if (empty($adminId)) {
            return;
        }

        SupportMessage::where('conversation_id', $conversation->id)
            ->whereNotNull('admin_notification_message_id')
            ->get()
            ->each(function (SupportMessage $msg) use ($adminId) {
                $this->telegram->deleteMessage($adminId, $msg->admin_notification_message_id);
            });
    }

    // ─── Working Hours ────────────────────────────────────────────────────

    public function isWithinWorkingHours(): bool
    {
        $now         = Carbon::now();
        $dayOfWeek   = (int) $now->format('N'); // 1=Mon … 7=Sun
        $workingDays = $this->getWorkingDaysArray();

        if (! in_array($dayOfWeek, $workingDays)) {
            return false;
        }

        [$startH, $startM] = $this->parseTime($this->settings->get('support_hours_start', '07:00'));
        [$endH,   $endM]   = $this->parseTime($this->settings->get('support_hours_end',   '18:00'));

        $start = $now->copy()->setTime($startH, $startM, 0);
        $end   = $now->copy()->setTime($endH,   $endM,   0);

        return $now->between($start, $end);
    }

    public function minutesUntilOpen(): int
    {
        $now         = Carbon::now();
        $workingDays = $this->getWorkingDaysArray();
        [$startH, $startM] = $this->parseTime($this->settings->get('support_hours_start', '07:00'));

        for ($i = 0; $i <= 7; $i++) {
            $candidate   = $now->copy()->addDays($i)->setTime($startH, $startM, 0);
            $candidateDay = (int) $candidate->format('N');

            if (in_array($candidateDay, $workingDays) && $candidate->gt($now)) {
                return (int) ceil($now->diffInMinutes($candidate, false));
            }
        }

        return 0;
    }

    public function formatTimeUntilOpen(): string
    {
        $minutes = $this->minutesUntilOpen();
        if ($minutes <= 0) return 'soon';

        $hours   = (int) floor($minutes / 60);
        $mins    = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours} hours {$mins} minutes";
        }
        if ($hours > 0) {
            return "{$hours} hours";
        }
        return "{$minutes} minutes";
    }

    public function buildSuccessMessage(string $userMessage): string
    {
        $start    = $this->settings->get('support_hours_start', '07:00');
        $end      = $this->settings->get('support_hours_end',   '18:00');
        $daysText = $this->getWorkingDaysText();
        $safeMsg  = htmlspecialchars($userMessage, ENT_XML1);

        $text = '';

        if (! $this->isWithinWorkingHours()) {
            $timeUntil = $this->formatTimeUntilOpen();
            $text .= "<blockquote>⏳ Our helpdesk is currently <b><u>CLOSED</u></b>.\n"
                   . "We will be back in {$timeUntil}.</blockquote>\n\n";
        }

        $text .= "<b>Message has been received:</b>\n"
               . "⚠️ <i>To help us assist you better, please send a longer message detailing the issue clearly. Include specific examples, what you encountered, and avoid sending greetings like 'Hi'. Also, refrain from submitting multiple support tickets as this may delay our response. Thank you!</i>\n\n"
               . "Thank you for reaching out to us! We have received your ticket and will respond to your inquiry <b>as soon as possible</b>. Your satisfaction is our priority, and we appreciate your patience.\n\n"
               . "Our helpdesk <u>operation hours are from {$start} - {$end}</u>, <u>{$daysText}.</u> "
               . "If you have any further questions, feel free to reach out to us. Have a great day!";

        return $text;
    }

    private function getWorkingDaysArray(): array
    {
        $raw = $this->settings->get('support_working_days', '1,2,3,4,5');
        return array_map('intval', explode(',', $raw));
    }

    private function getWorkingDaysText(): string
    {
        $days    = $this->getWorkingDaysArray();
        $names   = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
                    5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        sort($days);

        // If consecutive range, show "Monday - Friday"
        if (count($days) >= 2) {
            $first = reset($days);
            $last  = end($days);
            $range = range($first, $last);
            if ($days === $range) {
                return ($names[$first] ?? '') . ' - ' . ($names[$last] ?? '');
            }
        }

        return implode(', ', array_map(fn($d) => $names[$d] ?? '', $days));
    }

    private function parseTime(string $time): array
    {
        $parts = explode(':', $time);
        return [(int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0)];
    }

    /**
     * Send a reply to the user from admin, save admin message, update conversation.
     * Pass an UploadedFile as $imageFile to send a photo reply.
     */
    public function replyFromAdmin(SupportConversation $conversation, string $reply, ?\Illuminate\Http\UploadedFile $imageFile = null): bool
    {
        $keyboard = [
            'inline_keyboard' => [[
                ['text' => '💬 Reply Admin', 'callback_data' => 'support_reply_admin'],
            ]],
        ];

        $response    = null;
        $mediaType   = null;
        $sentFileId  = null;

        if ($imageFile) {
            $safeReply = $reply ? htmlspecialchars($reply, ENT_XML1) : '';
            $caption   = "💬 <b>Admin Reply</b>" . ($safeReply ? "\n\n{$safeReply}" : '');

            $response  = $this->telegram->sendPhotoUpload(
                $conversation->telegram_id,
                $imageFile,
                $caption,
                ['reply_markup' => $keyboard]
            );

            if ($response && ($response['ok'] ?? false)) {
                $mediaType  = 'photo';
                $photos     = $response['result']['photo'] ?? [];
                $largest    = end($photos);
                $sentFileId = $largest['file_id'] ?? null;
            }
        } else {
            $safeReply = htmlspecialchars($reply, ENT_XML1);
            $text = "💬 <b>Admin Reply Received</b>\n\n"
                . "Hello! Our support team has responded to your message.\n\n"
                . "━━━━━━━━━━━━━━━\n"
                . "<b>Admin Message:</b>\n\n"
                . "{$safeReply}\n"
                . "━━━━━━━━━━━━━━━\n\n"
                . "Need to continue the conversation? Tap the button below to reply.";

            $response = $this->telegram->sendMessage($conversation->telegram_id, $text, [
                'reply_markup' => $keyboard,
            ]);
        }

        if (!$response || !($response['ok'] ?? false)) {
            return false;
        }

        $telegramMsgId = $response['result']['message_id'] ?? null;

        SupportMessage::create([
            'conversation_id'    => $conversation->id,
            'sender_type'        => 'admin',
            'message'            => $reply,
            'media_type'         => $mediaType,
            'file_id'            => $sentFileId,
            'telegram_message_id'=> $telegramMsgId ? (int) $telegramMsgId : null,
            'is_read'            => true,
        ]);

        $now = now();
        $conversation->last_message        = $reply ?: '[photo]';
        $conversation->last_message_at     = $now;
        $conversation->last_admin_reply_at = $now;
        $conversation->unread_user_count   = ($conversation->unread_user_count ?? 0) + 1;
        $conversation->save();

        return true;
    }

    /**
     * Forward an admin's Telegram media message to the user as a support reply.
     * Used when the admin sends a photo/video while in the awaiting_admin_support_reply state.
     */
    public function replyFromAdminWithMedia(SupportConversation $conversation, string $caption, string $mediaType, ?string $fileId, int $telegramMsgId, string $adminTelegramId): bool
    {
        $keyboard = [
            'inline_keyboard' => [[
                ['text' => '💬 Reply Admin', 'callback_data' => 'support_reply_admin'],
            ]],
        ];

        $captionText = "💬 <b>Admin Reply</b>" . ($caption ? "\n\n" . htmlspecialchars($caption, ENT_XML1) : '');

        // Copy the media from admin's chat to the user's chat
        $response = $this->telegram->copyMessage(
            $conversation->telegram_id,
            $adminTelegramId,
            $telegramMsgId,
            [
                'caption'      => $captionText,
                'parse_mode'   => 'HTML',
                'reply_markup' => $keyboard,
            ]
        );

        if (!$response || !($response['ok'] ?? false)) {
            // Fallback: send a text reply if media copy fails and there's a caption
            if ($caption) {
                $response = $this->telegram->sendMessage(
                    $conversation->telegram_id,
                    "💬 <b>Admin Reply</b>\n\n" . htmlspecialchars($caption, ENT_XML1),
                    ['reply_markup' => $keyboard]
                );
            }
        }

        if (!$response || !($response['ok'] ?? false)) {
            return false;
        }

        $sentMsgId = $response['result']['message_id'] ?? null;

        SupportMessage::create([
            'conversation_id'    => $conversation->id,
            'sender_type'        => 'admin',
            'message'            => $caption,
            'media_type'         => $mediaType,
            'file_id'            => $fileId,
            'telegram_message_id'=> $sentMsgId ? (int) $sentMsgId : null,
            'is_read'            => true,
        ]);

        $now = now();
        $conversation->last_message        = $caption ?: "[{$mediaType}]";
        $conversation->last_message_at     = $now;
        $conversation->last_admin_reply_at = $now;
        $conversation->unread_user_count   = ($conversation->unread_user_count ?? 0) + 1;
        $conversation->save();

        return true;
    }

    /**
     * Handle /reply command from Telegram admin.
     */
    public function replyFromTelegramAdmin(string $adminTelegramId, string $userTelegramId, string $reply): void
    {
        $expectedAdminId = (string) $this->settings->get('support_admin_telegram_id', '5951238801');

        if ($adminTelegramId !== $expectedAdminId) {
            $this->telegram->sendMessage($adminTelegramId, '🚫 You are not authorized to use this command.');
            return;
        }

        $conversation = SupportConversation::where('telegram_id', $userTelegramId)->first();

        if (!$conversation) {
            $safeId = htmlspecialchars($userTelegramId, ENT_XML1);
            $this->telegram->sendMessage($adminTelegramId, "❌ No conversation found for Telegram ID <code>{$safeId}</code>.", []);
            return;
        }

        $success = $this->replyFromAdmin($conversation, $reply);

        $safeId = htmlspecialchars($userTelegramId, ENT_XML1);
        if ($success) {
            $this->telegram->sendMessage($adminTelegramId, "✅ Reply sent to {$safeId}.");
        } else {
            $this->telegram->sendMessage($adminTelegramId, "❌ Failed to send reply to {$safeId}. The user may have blocked the bot.");
        }
    }

    /**
     * Mark all user messages in conversation as read, reset unread_admin_count.
     */
    public function markConversationRead(SupportConversation $conversation): void
    {
        $conversation->messages()
            ->where('sender_type', 'user')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $conversation->unread_admin_count = 0;
        $conversation->save();
    }

    /**
     * Return the total unread admin message count across all conversations.
     */
    public function getUnreadAdminCount(): int
    {
        return (int) SupportConversation::sum('unread_admin_count');
    }

    /**
     * Try to delete the original Telegram message; mark is_deleted_from_chat = true on success.
     */
    public function deleteOriginalTelegramMessageIfPossible(SupportMessage $message): void
    {
        if ($message->is_deleted_from_chat) {
            return;
        }

        if (!$message->telegram_message_id || !$message->telegram_id) {
            return;
        }

        try {
            $response = $this->telegram->deleteMessage(
                $message->telegram_id,
                $message->telegram_message_id
            );

            if ($response && ($response['ok'] ?? false)) {
                $message->is_deleted_from_chat = true;
                $message->save();
            } else {
                Log::warning('SupportService: Could not delete Telegram message', [
                    'conversation_id'     => $message->conversation_id,
                    'telegram_message_id' => $message->telegram_message_id,
                    'response'            => $response,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('SupportService: Exception while deleting Telegram message', [
                'message' => $e->getMessage(),
                'support_message_id' => $message->id,
            ]);
        }
    }
}
