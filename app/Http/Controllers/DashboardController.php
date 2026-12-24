<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BusinessSetting;
use App\Services\LowStockService;
use App\Services\NotificationService;
use App\Services\ReportService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request, TenantContext $context, LowStockService $lowStock, NotificationService $notifications): View
    {
        $business = $context->business();

        $notifications->syncForUser($context, (int) $request->user()->id);

        $branches = Branch::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $subscription = $business->currentSubscription()?->load('plan');
        $settings = BusinessSetting::query()->where('business_id', $business->id)->first();
        $lowStockCount = $context->hasPermission('inventory.view')
            ? $lowStock->alerts((int) $business->id, $branches->pluck('id')->all())->count()
            : 0;

        $legacyRefundCount = $context->hasPermission('reports.view')
            ? $this->reports->legacyRefundCount((int) $business->id)
            : 0;

        return view('tenant.dashboard', [
            'business' => $business,
            'branches' => $branches,
            'subscription' => $subscription,
            'onboardingCompleted' => (bool) $settings?->onboarding_completed_at,
            'settings' => $settings,
            'lowStockCount' => $lowStockCount,
            'legacyRefundCount' => $legacyRefundCount,
        ]);
    }
}
