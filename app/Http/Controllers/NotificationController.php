<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\AppNotification;
use App\Services\NotificationService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context, NotificationService $notifications): View
    {
        abort_unless($context->isSet(), 403);

        $userId = (int) $request->user()->id;
        $notifications->syncForUser($context, $userId);

        $items = AppNotification::query()
            ->where('business_id', $context->businessId())
            ->where('user_id', $userId)
            ->orderByDesc('read_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return view('tenant.notifications.index', [
            'business' => $context->business(),
            'notifications' => $items,
            'unreadCount' => $items->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Request $request, TenantContext $context, AppNotification $notification): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        abort_unless($context->isSet(), 403);
        abort_unless((int) $notification->business_id === (int) $context->businessId(), 404);
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 404);

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'id' => (int) $notification->id,
                'unread' => AppNotification::query()
                    ->where('business_id', $context->businessId())
                    ->where('user_id', (int) $request->user()->id)
                    ->whereNull('read_at')
                    ->count(),
            ]);
        }

        return back();
    }

    public function markAllRead(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        abort_unless($context->isSet(), 403);

        AppNotification::query()
            ->where('business_id', $context->businessId())
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'unread' => 0]);
        }

        return back()->with('status', 'All alerts marked as read.');
    }
}
