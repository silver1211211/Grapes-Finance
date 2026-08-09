<?php

namespace App\Http\Controllers;

use App\Jobs\CreditAdminTaskClaim;
use App\Models\AdminRedPacketClaim;
use App\Models\AdminRedPacketTask;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TrackClickController extends Controller
{
    /**
     * GET — Signature validated by 'signed' middleware.
     *
     * Credits the user synchronously, then shows a 5-second countdown page
     * before redirecting. No queue worker required.
     */
    public function claimAdminTask(Request $request, AdminRedPacketTask $task, User $user): RedirectResponse
    {
        $destination = $task->claim_link_url
            ?: ('https://t.me/' . config('telegram.bot_username', ''));

        // Already claimed — silent redirect
        $alreadyClaimed = AdminRedPacketClaim::where('admin_red_packet_task_id', $task->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyClaimed) {
            Log::info("TrackClick: user {$user->id} already claimed task {$task->id} — redirecting.");
            return redirect()->away($destination);
        }

        // Task no longer claimable — silent redirect
        if (!$task->isActive()) {
            Log::info("TrackClick: task {$task->id} is not active — redirecting user {$user->id}.");
            return redirect()->away($destination);
        }

        // Deduplication lock — prevents double-click
        $lockKey = "art_dispatch_{$task->id}_{$user->id}";

        if (!Cache::add($lockKey, true, now()->addSeconds(30))) {
            return redirect()->away($destination);
        }

        // Dispatch credit job with 8-second background delay — user never sees the countdown
        CreditAdminTaskClaim::dispatch($task->id, $user->id)
            ->delay(now()->addSeconds(8));

        Log::info("TrackClick: dispatched CreditAdminTaskClaim(task={$task->id}, user={$user->id}) with 8s delay.");

        // Redirect instantly — user has no idea we are counting in the background
        return redirect()->away($destination);
    }
}
