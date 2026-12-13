<?php
namespace App\Http\Controllers\Dashboard;

use App\Events\AdminNotificationHandled;
use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use Illuminate\Http\Request;

/**
 * Admin work queue (docs/NOTIFICATIONS_SYSTEM.md §9): one item per fact for the whole team.
 * Open / Handled tabs, filter by type; read state is per admin, handled state is shared.
 * Every action answers JSON to fetch / Echo callers and redirects otherwise.
 */
class NotificationController extends Controller
{
    public function getNotifications(Request $request)
    {
        $status = in_array($request->query('status'), ['open', 'handled', 'all'], true) ? $request->query('status') : 'open';
        $type   = $request->query('type');
        $admin  = $request->user();

        $notifications = AdminNotification::with('handler')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'handled', fn ($q) => $q->whereNotNull('handled_at'))
            ->when($type, fn ($q, $v) => $q->where('type', $v))
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")
            ->latest()
            ->paginate(min(max($request->integer('per_page', 20), 1), 100))
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $notifications->getCollection()->map(fn (AdminNotification $n) => $n->toDashboardArray($admin))->values(),
                'meta' => [
                    'current_page' => $notifications->currentPage(),
                    'last_page'    => $notifications->lastPage(),
                    'per_page'     => $notifications->perPage(),
                    'total'        => $notifications->total(),
                ],
            ]);
        }

        $counts = [
            'open'    => AdminNotification::open()->count(),
            'handled' => AdminNotification::whereNotNull('handled_at')->count(),
        ];
        $types = AdminNotification::query()->distinct()->orderBy('type')->pluck('type');

        return view('dashboard.pages.notifications.index', compact('notifications', 'status', 'type', 'types', 'counts', 'admin'));
    }

    public function unreadCount(Request $request)
    {
        return response()->json(['data' => ['unread_count' => self::unreadFor($request->user())]]);
    }

    public static function unreadFor($admin): int
    {
        return AdminNotification::open()->unreadBy($admin)->count();
    }

    /**
     * Opens an item: marks it read for this admin, then goes to the item's page.
     */
    public function open(Request $request, AdminNotification $notification)
    {
        $notification->markReadBy($request->user());

        return redirect()->to($notification->link() ?? route('Admin.notifications'));
    }

    public function markAsRead(Request $request, ?AdminNotification $notification = null)
    {
        $notification ??= AdminNotification::find($request->input('id'));
        if (! $notification) {
            return response()->json(['success' => false], 404);
        }
        $notification->markReadBy($request->user());

        return $request->expectsJson() ? response()->json(['success' => true]) : back();
    }

    public function ReadAll(Request $request)
    {
        AdminNotification::open()->unreadBy($request->user())->get()->each->markReadBy($request->user());

        return $request->expectsJson() ? response()->json(['success' => true]) : back();
    }

    /**
     * An admin closes an item by hand (dispute checked, refund confirmed, account settled…).
     */
    public function handle(Request $request, AdminNotification $notification)
    {
        if (! $notification->handled_at) {
            $notification->update(['handled_at' => now(), 'handled_by' => $request->user()->id]);
            event(new AdminNotificationHandled($notification));
        }

        return $this->done(__('Marked as handled.'));
    }
}
