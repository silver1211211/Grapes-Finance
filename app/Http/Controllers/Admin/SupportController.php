<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Services\SupportService;
use App\Services\TelegramService;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    public function __construct(
        private SupportService $supportService,
        private TelegramService $telegram,
    ) {}

    public function index()
    {
        $conversations = SupportConversation::orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->get();

        $unreadTotal = $this->supportService->getUnreadAdminCount();

        return view('admin.support.index', compact('conversations', 'unreadTotal'));
    }

    public function serveMedia(SupportMessage $message)
    {
        if (!$message->file_id) {
            abort(404);
        }

        $file = $this->telegram->downloadFile($message->file_id);

        if (!$file) {
            abort(404, 'Could not retrieve file from Telegram.');
        }

        return response($file['body'])
            ->header('Content-Type', $file['contentType'])
            ->header('Cache-Control', 'private, max-age=3600');
    }

    public function show(SupportConversation $conversation)
    {
        $this->supportService->markConversationRead($conversation);

        $conversation->load('messages');

        return view('admin.support.show', compact('conversation'));
    }

    public function reply(Request $request, SupportConversation $conversation)
    {
        $request->validate([
            'reply' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'max:5120'],
        ]);

        $replyText = trim($request->reply ?? '');
        $imageFile = $request->file('image');

        if ($replyText === '' && !$imageFile) {
            return redirect()->back()->withErrors(['reply' => 'Please type a message or attach an image.']);
        }

        $success = $this->supportService->replyFromAdmin($conversation, $replyText, $imageFile);

        if ($success) {
            $this->supportService->deleteAdminNotifications($conversation);
            return redirect()->back()->with('success', 'Reply sent successfully.');
        }

        return redirect()->back()->withErrors(['reply' => 'Failed to send reply. The user may have blocked the bot.']);
    }

    public function close(SupportConversation $conversation)
    {
        $conversation->status = 'closed';
        $conversation->save();

        return redirect()->back()->with('success', 'Conversation closed.');
    }

    public function ban(SupportConversation $conversation)
    {
        $conversation->support_banned = true;
        $conversation->save();

        return redirect()->back()->with('success', 'User has been banned from support.');
    }

    public function unban(SupportConversation $conversation)
    {
        $conversation->support_banned = false;
        $conversation->save();

        return redirect()->back()->with('success', 'User has been unbanned from support.');
    }
}
