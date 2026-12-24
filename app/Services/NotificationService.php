<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Customer;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Builds the current alerts for a user and stores them as in-app notifications.
 * Alerts are filtered by permission, module and branch access.
 */
class NotificationService
{
    public function __construct(
        private readonly LowStockService $lowStock,
        private readonly ModuleAccessService $moduleAccess,
    ) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function currentAlerts(TenantContext $context, ?int $branchId = null): Collection
    {
        $businessId = (int) $context->businessId();

        $alerts = collect();

        if ($context->hasPermission('inventory.view')) {
            $branchIds = $branchId !== null
                ? [$branchId]
                : ($context->branchIds() ?? \App\Models\Branch::query()
                    ->where('business_id', $businessId)
                    ->pluck('id')
                    ->all());

            foreach ($this->lowStock->alerts($businessId, $branchIds) as $alert) {
                $product = $alert['product'];
                $branch = $alert['branch'];

                $alerts->push([
                    'dedupe_key' => 'low_stock:'.$branch->id.':'.$product->id,
                    'branch_id' => $branch->id,
                    'type' => 'low_stock',
                    'level' => 'warning',
                    'title' => 'Low stock: '.$product->name,
                    'message' => $product->name.' at '.$branch->name.' has '.$this->qty($alert['quantity']).' left. Alert level: '.$this->qty($alert['threshold']).'.',
                    'action_url' => route('inventory.index', ['low' => 1]),
                    'data' => [
                        'product_id' => $product->id,
                        'branch_id' => $branch->id,
                        'quantity' => $alert['quantity'],
                        'threshold' => $alert['threshold'],
                    ],
                ]);
            }
        }

        if ($context->hasPermission('finance.view') || $context->hasPermission('customers.view')) {
            $customers = Customer::query()
                ->where('business_id', $businessId)
                ->where('outstanding_balance', '>', 0)
                ->orderByDesc('outstanding_balance')
                ->limit(25)
                ->get();

            foreach ($customers as $customer) {
                $alerts->push([
                    'dedupe_key' => 'customer_balance:'.$customer->id,
                    'branch_id' => null,
                    'type' => 'customer_balance',
                    'level' => 'info',
                    'title' => 'Customer balance due: '.$customer->name,
                    'message' => $customer->name.' has an outstanding balance of '.number_format((float) $customer->outstanding_balance, 2).'.',
                    'action_url' => route('customers.show', $customer),
                    'data' => ['customer_id' => $customer->id],
                ]);
            }
        }

        if ($context->hasPermission('purchases.view')) {
            $orders = PurchaseOrder::query()
                ->where('business_id', $businessId)
                ->whereIn('status', [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
                ->orderBy('created_at')
                ->limit(25)
                ->get();

            foreach ($orders as $order) {
                $alerts->push([
                    'dedupe_key' => 'purchase_pending:'.$order->id,
                    'branch_id' => $order->branch_id,
                    'type' => 'purchase_pending',
                    'level' => 'info',
                    'title' => 'Purchase order '.$order->po_number.' needs action',
                    'message' => 'Purchase order '.$order->po_number.' is '.str_replace('_', ' ', $order->status).' and has not been fully received.',
                    'action_url' => route('purchase-orders.show', $order),
                    'data' => ['purchase_order_id' => $order->id],
                ]);
            }
        }

        if ($this->moduleAccess->allows($context, 'grocery', 'view', $branchId)) {
            $batches = ProductBatch::query()
                ->where('business_id', $businessId)
                ->where('quantity', '>', 0)
                ->whereNotNull('expiry_date')
                ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
                ->with(['product', 'branch'])
                ->orderBy('expiry_date')
                ->limit(25)
                ->get();

            foreach ($batches as $batch) {
                $alerts->push([
                    'dedupe_key' => 'batch_expiring:'.$batch->id,
                    'branch_id' => $batch->branch_id,
                    'type' => 'batch_expiring',
                    'level' => 'warning',
                    'title' => 'Batch expiring soon: '.($batch->product?->name ?? 'Product'),
                    'message' => 'Batch '.$batch->batch_number.' expires on '.$batch->expiry_date?->format('Y-m-d').' with '.$this->qty($batch->quantity).' in stock.',
                    'action_url' => route('batches.index'),
                    'data' => ['batch_id' => $batch->id],
                ]);
            }
        }

        return $alerts->values();
    }

    public function syncForUser(TenantContext $context, int $userId, ?int $branchId = null): void
    {
        $businessId = (int) $context->businessId();

        foreach ($this->currentAlerts($context, $branchId) as $alert) {
            $dedupeKey = substr($userId.':'.$alert['dedupe_key'], 0, 190);

            $existing = AppNotification::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('user_id', $userId)
                ->where('dedupe_key', $dedupeKey)
                ->first();

            if ($existing === null) {
                $notification = new AppNotification([
                    'branch_id' => $alert['branch_id'],
                    'user_id' => $userId,
                    'dedupe_key' => $dedupeKey,
                    'type' => $alert['type'],
                    'level' => $alert['level'],
                    'title' => $alert['title'],
                    'message' => $alert['message'],
                    'action_url' => $alert['action_url'],
                    'data' => $alert['data'],
                ]);
                $notification->business_id = $businessId;
                $notification->save();
            } else {
                $existing->fill([
                    'title' => $alert['title'],
                    'message' => $alert['message'],
                    'action_url' => $alert['action_url'],
                    'level' => $alert['level'],
                    'data' => $alert['data'],
                ])->save();
            }
        }
    }

    public function unreadCount(TenantContext $context, int $userId): int
    {
        return AppNotification::query()
            ->where('business_id', $context->businessId())
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    private function qty(string|float $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3), '0'), '.');
    }
}
