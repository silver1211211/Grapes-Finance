<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminRedPacketClaim;
use App\Models\AdminRedPacketTask;
use App\Models\RedPacket;
use App\Models\RedPacketActivityLog;
use App\Models\RedPacketBatch;
use App\Services\RedPacketService;
use Illuminate\Http\Request;

class RedPacketController extends Controller
{
    public function __construct(private RedPacketService $service) {}

    public function index()
    {
        // Admin tasks (new system — left panel)
        $adminTasks      = AdminRedPacketTask::latest()->get();
        $activeAdminTask = $adminTasks->firstWhere('status', 'active');

        $recentAdminClaims = AdminRedPacketClaim::with('user')
            ->latest()
            ->limit(25)
            ->get();

        // User-bought red packet batches (right panel)
        $userBatches = RedPacketBatch::with('sender')
            ->withCount('packets')
            ->latest()
            ->paginate(20, ['*'], 'batches_page');

        // Legacy: user-created packets without a batch record (created before batches were tracked)
        $legacyUserPackets = RedPacket::whereNotNull('created_by_user_id')
            ->whereNull('batch_id')
            ->withCount('claims')
            ->latest()
            ->limit(30)
            ->get();

        // Activity log
        $activityLogs = RedPacketActivityLog::latest()->limit(30)->get();

        return view('admin.red-packets.index', compact(
            'adminTasks',
            'activeAdminTask',
            'recentAdminClaims',
            'userBatches',
            'legacyUserPackets',
            'activityLogs'
        ));
    }

    // Redirect create page to index (modal handles creation now)
    public function create()
    {
        return redirect()->route('admin.red-packets.index');
    }

    // Store admin red packet task — supports both AJAX and normal form
    public function storeAdminTask(Request $request)
    {
        $validated = $request->validate([
            'title'                 => 'nullable|string|max:200',
            'total_claims'          => 'required|integer|min:1|max:100000',
            'total_trx_reward_pool' => 'required|numeric|min:0.00000001',
            'status'                => 'required|in:active,inactive',
            'claim_link_url'        => 'nullable|url|max:500',
        ]);

        $task = $this->service->createAdminTask($validated);

        if ($request->expectsJson()) {
            return response()->json([
                'success'          => true,
                'message'          => 'Admin Red Packet Task created successfully.',
                'task'             => $task,
                'display_balance'  => $task->display_balance,
                'remaining_claims' => $task->remaining_claims,
                'claim_link'       => $task->claimLink(),
            ]);
        }

        return redirect()->route('admin.red-packets.index')
            ->with('success', 'Admin Red Packet Task created successfully.');
    }

    // Update admin task — auto-sets status based on claim/pool logic
    public function updateAdminTask(Request $request, AdminRedPacketTask $task)
    {
        $validated = $request->validate([
            'title'                 => 'nullable|string|max:200',
            'total_claims'          => 'required|integer|min:1|max:100000',
            'total_trx_reward_pool' => 'required|numeric|min:0.00000001',
            'claim_link_url'        => 'nullable|url|max:500',
        ]);

        $updated = $this->service->updateAdminTask($task, $validated);

        if ($request->expectsJson()) {
            return response()->json([
                'success'         => true,
                'message'         => 'Task updated. Status set to ' . $updated->status . '.',
                'task'            => $updated,
                'display_balance' => $updated->display_balance,
                'status'          => $updated->status,
            ]);
        }

        return redirect()->route('admin.red-packets.index')
            ->with('success', 'Task updated. Status automatically set to ' . $updated->status . '.');
    }

    // Toggle status for admin task
    public function toggleAdminTask(Request $request, AdminRedPacketTask $task)
    {
        if ($task->status === 'completed') {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Cannot reactivate a completed task.'], 422);
            }
            return back()->with('error', 'Cannot reactivate a completed task.');
        }

        $newStatus = $task->status === 'active' ? 'inactive' : 'active';
        $task->update(['status' => $newStatus]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $newStatus]);
        }

        return redirect()->route('admin.red-packets.index')
            ->with('success', 'Task status updated to ' . $newStatus . '.');
    }

    // Delete admin task
    public function destroyAdminTask(Request $request, AdminRedPacketTask $task)
    {
        $task->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('admin.red-packets.index')
            ->with('success', 'Admin Red Packet Task deleted.');
    }

    // ── Legacy routes kept for backward compatibility ─────────────────────────

    public function store(Request $request)
    {
        $validated = $request->validate([
            'from_name'        => 'required|string|max:200',
            'display_balance'  => 'required|numeric|min:0',
            'display_currency' => 'required|string|max:20',
            'total_count'      => 'required|integer|min:1|max:10000',
            'claim_url'        => 'nullable|url|max:500',
            'reward_trx'       => 'required|numeric|min:0',
            'expires_hours'    => 'required|integer|min:1|max:720',
            'status'           => 'required|in:active,inactive',
        ]);

        $totalTrx = (float) $validated['reward_trx'];

        $packet = RedPacket::create([
            'from_name'            => $validated['from_name'],
            'display_balance'      => $validated['display_balance'],
            'display_currency'     => strtoupper($validated['display_currency']),
            'total_count'          => $validated['total_count'],
            'remaining_count'      => $validated['total_count'],
            'claim_url'            => $validated['claim_url'] ?? '',
            'reward_trx'           => $totalTrx,
            'remaining_amount_trx' => $totalTrx,
            'expires_at'           => now()->addHours((int) $validated['expires_hours']),
            'status'               => $validated['status'],
        ]);

        if (empty($validated['claim_url'])) {
            $botUsername = config('telegram.bot_username', '');
            if ($botUsername) {
                $packet->update([
                    'claim_url' => "https://t.me/{$botUsername}?start=claim_rp_{$packet->id}",
                ]);
            }
        }

        return redirect()->route('admin.red-packets.index')
            ->with('success', 'Red Packet created successfully.');
    }

    public function toggleStatus(RedPacket $packet)
    {
        $packet->update(['status' => $packet->status === 'active' ? 'inactive' : 'active']);

        return redirect()->route('admin.red-packets.index')
            ->with('success', 'Status updated to ' . $packet->fresh()->status . '.');
    }

    public function destroy(RedPacket $packet)
    {
        $packet->delete();

        return redirect()->route('admin.red-packets.index')
            ->with('success', 'Red Packet deleted.');
    }
}
