<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\Sale;
use App\Services\LowStockService;
use App\Services\ModuleAccessService;
use App\Services\NotificationService;
use App\Services\PlanEntitlements;
use App\Services\ReportService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly LowStockService $lowStock,
        private readonly PlanEntitlements $entitlements,
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    public function index(Request $request, TenantContext $context, NotificationService $notifications): View
    {
        $business = $context->business();
        $userId = (int) $request->user()->id;

        $notifications->syncForUser($context, $userId);

        $branches = $this->accessibleBranches($context, $business);
        $subscription = $business->currentSubscription()?->load('plan');
        $settings = BusinessSetting::query()->where('business_id', $business->id)->first();
        $summary = $this->summaryData($context, $userId);

        $legacyRefundCount = $context->hasPermission('reports.view')
            ? $this->reports->legacyRefundCount((int) $business->id)
            : 0;

        return view('tenant.dashboard', [
            'business' => $business,
            'branches' => $branches,
            'subscription' => $subscription,
            'onboardingCompleted' => (bool) $settings?->onboarding_completed_at,
            'settings' => $settings,
            'legacyRefundCount' => $legacyRefundCount,
            'quickActions' => $this->quickActions($context, $business),
        ] + $summary);
    }

    public function summary(Request $request, TenantContext $context): JsonResponse
    {
        $userId = (int) $request->user()->id;

        return response()->json([
            'ok' => true,
            'updated_at' => now()->format('H:i'),
        ] + $this->summaryData($context, $userId));
    }

    /**
     * Shared numbers for the first page load and the AJAX refresh.
     *
     * @return array<string, mixed>
     */
    private function summaryData(TenantContext $context, int $userId): array
    {
        $business = $context->business();
        $branches = $this->accessibleBranches($context, $business);
        $branchIds = $branches->pluck('id')->all();

        // Low stock alerts, only for users who can see inventory.
        $lowStockItems = collect();
        if ($context->hasPermission('inventory.view')) {
            $lowStockItems = $this->lowStock->alerts((int) $business->id, $branchIds);
        }

        // Sales totals, only for users who can see sales.
        $canViewSales = $context->hasPermission('sales.view');
        $todayTotal = 0.0;
        $todayCount = 0;
        $monthTotal = 0.0;
        $monthCount = 0;
        if ($canViewSales && $branchIds !== []) {
            $base = Sale::query()
                ->where('business_id', $business->id)
                ->whereIn('branch_id', $branchIds);

            $todayQuery = (clone $base)->whereBetween('sold_at', [now()->startOfDay(), now()->endOfDay()]);
            $todayTotal = round((float) (clone $todayQuery)->sum('total'), 2);
            $todayCount = (clone $todayQuery)->count();

            $monthQuery = (clone $base)->where('sold_at', '>=', now()->startOfMonth());
            $monthTotal = round((float) (clone $monthQuery)->sum('total'), 2);
            $monthCount = (clone $monthQuery)->count();
        }

        // Alerts panel, same visibility rule as the Alerts menu item.
        $canSeeAlerts = $this->canSeeAlerts($context, $business);
        $recentAlerts = $canSeeAlerts ? $this->recentAlerts($business, $userId) : collect();
        $unreadAlerts = $canSeeAlerts
            ? AppNotification::query()
                ->where('business_id', $business->id)
                ->where('user_id', $userId)
                ->whereNull('read_at')
                ->count()
            : 0;

        return [
            'canViewSales' => $canViewSales,
            'todaySalesTotal' => $todayTotal,
            'todaySalesCount' => $todayCount,
            'monthSalesTotal' => $monthTotal,
            'monthSalesCount' => $monthCount,
            'lowStockCount' => $context->hasPermission('inventory.view') ? $lowStockItems->count() : 0,
            'lowStockItems' => $lowStockItems->take(5)->values()->map(fn (array $row) => [
                'product' => (string) ($row['product']->name ?? ''),
                'branch' => (string) ($row['branch']->name ?? ''),
                'quantity' => (string) $row['quantity'],
                'threshold' => (string) $row['threshold'],
            ])->all(),
            'canSeeAlerts' => $canSeeAlerts,
            'unreadAlerts' => $unreadAlerts,
            'recentAlerts' => $recentAlerts->map(fn (AppNotification $alert) => [
                'id' => (int) $alert->id,
                'title' => (string) $alert->title,
                'message' => (string) $alert->message,
                'level' => (string) ($alert->level ?: 'info'),
                'action_url' => $alert->action_url,
                'is_read' => $alert->isRead(),
                'created_at' => $alert->created_at?->format('d M Y H:i'),
            ])->all(),
        ];
    }

    /**
     * @return Collection<int, Branch>
     */
    private function accessibleBranches(TenantContext $context, Business $business): Collection
    {
        return Branch::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    private function canSeeAlerts(TenantContext $context, Business $business): bool
    {
        $item = collect(config('navigation.admin', []))->firstWhere('route', 'notifications.index');
        if ($item === null) {
            return false;
        }

        $permissions = $item['permissions'] ?? [];
        if ($permissions !== [] && ! collect($permissions)->contains(fn (string $p) => $context->hasPermission($p))) {
            return false;
        }

        if (! empty($item['feature']) && ! $this->entitlements->hasFeature($business, (string) $item['feature'])) {
            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, AppNotification>
     */
    private function recentAlerts(Business $business, int $userId): Collection
    {
        return AppNotification::query()
            ->where('business_id', $business->id)
            ->where('user_id', $userId)
            ->orderByDesc('read_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();
    }

    /**
     * Shortcut buttons for the actions this user and plan allow.
     *
     * @return array<int, array{label: string, href: string, icon: string, primary: bool}>
     */
    private function quickActions(TenantContext $context, Business $business): array
    {
        $actions = [];

        if ($context->hasPermission('sales.create') && $this->entitlements->hasFeature($business, 'pos')) {
            $actions[] = ['label' => 'New sale', 'href' => route('pos.index'), 'icon' => 'point_of_sale', 'primary' => true];
        }
        if ($context->hasPermission('sales.view')) {
            $actions[] = ['label' => 'Sales', 'href' => route('sales.index'), 'icon' => 'receipt_long', 'primary' => false];
        }
        if ($context->hasPermission('products.view')) {
            $actions[] = ['label' => 'Products', 'href' => route('products.index'), 'icon' => 'inventory_2', 'primary' => false];
        }
        if ($context->hasPermission('customers.view')) {
            $actions[] = ['label' => 'Customers', 'href' => route('customers.index'), 'icon' => 'group', 'primary' => false];
        }
        if ($context->hasPermission('inventory.view') && $this->entitlements->hasFeature($business, 'inventory')) {
            $actions[] = ['label' => 'Inventory', 'href' => route('inventory.index'), 'icon' => 'warehouse', 'primary' => false];
        }
        if ($context->hasPermission('purchases.view') && $this->entitlements->hasFeature($business, 'purchases')) {
            $actions[] = ['label' => 'Purchase orders', 'href' => route('purchase-orders.index'), 'icon' => 'local_shipping', 'primary' => false];
        }
        if ($context->hasPermission('reports.view') && $this->entitlements->hasFeature($business, 'reports')) {
            $actions[] = ['label' => 'Reports', 'href' => route('reports.index'), 'icon' => 'monitoring', 'primary' => false];
        }
        if ($context->hasPermission('restaurant.kitchen.view')
            && $this->moduleAccess->allowsBusinessModule($business, 'restaurant')) {
            $actions[] = ['label' => 'Kitchen display', 'href' => route('restaurant.kitchen'), 'icon' => 'soup_kitchen', 'primary' => false];
        }

        return $actions;
    }
}
