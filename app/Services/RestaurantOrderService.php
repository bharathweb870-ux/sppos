<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\KitchenOrder;
use App\Models\KitchenOrderItem;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Product;
use App\Models\RestaurantOrderEvent;
use App\Models\RestaurantTable;
use App\Models\RestaurantTableSection;
use App\Models\User;
use App\Models\WaiterAssignment;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Restaurant order lifecycle on top of the shared kitchen_orders table.
 * All price and modifier calculations are done on the server.
 */
class RestaurantOrderService
{
    public function __construct(
        private readonly ModifierService $modifiers,
        private readonly InvoiceNumberService $numbers,
        private readonly RestaurantAccessService $access,
        private readonly PricingService $pricing,
    ) {
    }

    public function createOrder(TenantContext $context, User $user, array $data): KitchenOrder
    {
        $business = $context->business();
        $businessId = (int) $business->id;
        $branchId = (int) $data['branch_id'];
        $orderType = $data['order_type'] ?? 'dine_in';
        $tableId = $orderType === 'dine_in' ? (int) ($data['restaurant_table_id'] ?? 0) : null;

        $order = DB::transaction(function () use ($businessId, $branchId, $orderType, $tableId, $data, $user, $context) {
            $table = null;
            if ($orderType === 'dine_in') {
                if (! $tableId) {
                    throw ValidationException::withMessages(['restaurant_table_id' => 'Select an available table for a dine-in order.']);
                }
                $table = RestaurantTable::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('branch_id', $branchId)
                    ->whereKey($tableId)
                    ->lockForUpdate()
                    ->first();
                if ($table === null || ! $table->is_active) {
                    throw ValidationException::withMessages(['restaurant_table_id' => 'Select a valid active table.']);
                }
                if (in_array($table->status, ['out_of_service', 'cleaning'], true)) {
                    throw ValidationException::withMessages(['restaurant_table_id' => 'This table is not available right now.']);
                }
                $activeExists = KitchenOrder::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('restaurant_table_id', $table->id)
                    ->whereNotIn('status', ['completed', 'cancelled', 'merged'])
                    ->whereNull('merged_into_order_id')
                    ->whereNull('sale_id')
                    ->where('bill_status', '!=', 'finalized')
                    ->exists();
                if ($activeExists || $table->status === 'occupied') {
                    throw ValidationException::withMessages(['restaurant_table_id' => 'This table already has an active order. Transfer or merge the existing order first.']);
                }
                if ($table->status === 'reserved' && empty($data['allow_reserved'])) {
                    throw ValidationException::withMessages(['restaurant_table_id' => 'This table is reserved. Change its status before opening an order.']);
                }
                $table->status = RestaurantTable::STATUS_OCCUPIED;
                $table->reserved_at = null;
                $table->reservation_note = null;
                $table->save();
            }

            if ($orderType === 'delivery') {
                foreach (['customer_phone' => 'phone', 'delivery_address' => 'delivery address'] as $field => $label) {
                    if (trim((string) ($data[$field] ?? '')) === '') {
                        throw ValidationException::withMessages([$field => 'Enter a '.$label.' for delivery orders.']);
                    }
                }
            }

            $waiterId = $this->validatedWaiterId($context, $branchId, $data['waiter_id'] ?? null);

            $order = new KitchenOrder([
                'branch_id' => $branchId,
                'restaurant_table_id' => $table?->id,
                'order_type' => $orderType,
                'status' => 'open',
                'waiter_id' => $waiterId,
                'customer_id' => $data['customer_id'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? null,
                'delivery_instructions' => $data['delivery_instructions'] ?? null,
                'delivery_staff_id' => $this->validatedWaiterId($context, $branchId, $data['delivery_staff_id'] ?? null),
                'delivery_fee' => number_format((float) ($data['delivery_fee'] ?? 0), 2, '.', ''),
                'notes' => $data['notes'] ?? null,
                'bill_status' => 'open',
            ]);
            $order->business_id = $businessId;
            $order->order_number = $this->numbers->next($businessId, 'restaurant_order', 'ORD');
            $order->save();

            $settings = $this->settings($businessId);
            $order->service_charge_rate = ($settings?->service_charge_enabled ? (string) $settings->service_charge_rate : '0.00');
            $order->save();

            WaiterAssignment::query()->create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'kitchen_order_id' => $order->id,
                'from_waiter_id' => null,
                'to_waiter_id' => $waiterId,
                'changed_by' => $user->id,
                'reason' => 'Order created',
            ]);

            $this->event($order, 'created', $user, ['order_type' => $orderType]);

            return $order->fresh(['table', 'waiter', 'orderItems']);
        });

        return $order;
    }

    public function addItem(TenantContext $context, KitchenOrder $order, User $user, array $data): KitchenOrderItem
    {
        if (! $order->isActive()) {
            throw ValidationException::withMessages(['order' => 'This order is closed.']);
        }
        if ($order->isBillLocked()) {
            throw ValidationException::withMessages(['order' => 'The bill is finalized. Add a new order instead.']);
        }

        $businessId = (int) $context->businessId();
        $product = Product::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->whereKey((int) ($data['product_id'] ?? 0))
            ->first();
        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => 'Select an available product.']);
        }

        $quantity = max(0.001, round((float) ($data['quantity'] ?? 1), 3));
        $modifierIds = array_values(array_map('intval', array_filter((array) ($data['modifiers'] ?? []), fn ($v) => $v !== null && $v !== '')));
        $snapshot = $this->modifiers->resolve($product, $modifierIds);

        $settings = $this->settings($businessId);
        $taxRate = ($settings?->tax_enabled) ? (string) $product->tax_rate : '0.00';
        $price = $this->pricing->resolvePrice($product, null, $quantity, $order->customer);

        $item = KitchenOrderItem::query()->create([
            'business_id' => $businessId,
            'branch_id' => $order->branch_id,
            'kitchen_order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'quantity' => number_format($quantity, 3, '.', ''),
            'unit_price' => number_format((float) $price, 2, '.', ''),
            'tax_rate' => $taxRate,
            'discount_amount' => '0.00',
            'modifiers' => $snapshot,
            'notes' => $data['notes'] ?? null,
            'kitchen_status' => 'pending',
            'added_by' => $user->id,
        ]);

        $this->event($order, 'item_added', $user, ['item_id' => $item->id, 'name' => $item->product_name]);
        $this->recalculateTotals($order->fresh());

        return $item;
    }

    public function updateItem(TenantContext $context, KitchenOrder $order, KitchenOrderItem $item, User $user, array $data): KitchenOrderItem
    {
        if ($item->kitchen_order_id !== $order->id) {
            throw ValidationException::withMessages(['item' => 'Item does not belong to this order.']);
        }
        if (! $order->isActive() || $order->isBillLocked()) {
            throw ValidationException::withMessages(['order' => 'This order cannot be edited.']);
        }
        if ($item->kitchen_status === 'cancelled') {
            throw ValidationException::withMessages(['item' => 'This item is cancelled.']);
        }

        if (array_key_exists('quantity', $data)) {
            if ($item->kot_ticket_id !== null) {
                throw ValidationException::withMessages(['quantity' => 'This item was already sent to the kitchen. Cancel it and add a new item.']);
            }
            $quantity = round((float) $data['quantity'], 3);
            if ($quantity <= 0) {
                return $this->removeItem($context, $order, $item, $user);
            }
            $item->quantity = number_format($quantity, 3, '.', '');
        }
        if (array_key_exists('notes', $data)) {
            $item->notes = $data['notes'];
        }
        $item->save();
        $this->event($order, 'item_updated', $user, ['item_id' => $item->id]);
        $this->recalculateTotals($order->fresh());

        return $item;
    }

    public function removeItem(TenantContext $context, KitchenOrder $order, KitchenOrderItem $item, User $user): KitchenOrderItem
    {
        if ($item->kitchen_order_id !== $order->id) {
            throw ValidationException::withMessages(['item' => 'Item does not belong to this order.']);
        }
        if (! $order->isActive() || $order->isBillLocked()) {
            throw ValidationException::withMessages(['order' => 'This order cannot be edited.']);
        }

        if ($item->kot_ticket_id === null) {
            $item->delete();
            $this->event($order, 'item_removed', $user, ['item_id' => $item->id, 'name' => $item->product_name]);
        } else {
            $item->kitchen_status = 'cancelled';
            $item->save();
            KitchenTicketItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->where('kitchen_order_item_id', $item->id)
                ->update(['status' => 'cancelled']);
            $this->event($order, 'item_cancelled', $user, ['item_id' => $item->id, 'name' => $item->product_name]);
        }
        $this->recalculateTotals($order->fresh());

        return $item;
    }

    public function sendKitchen(TenantContext $context, KitchenOrder $order, User $user): KitchenTicket
    {
        if (! $order->isActive()) {
            throw ValidationException::withMessages(['order' => 'This order is closed.']);
        }
        if ($order->isBillLocked()) {
            throw ValidationException::withMessages(['order' => 'The bill is finalized.']);
        }

        return DB::transaction(function () use ($context, $order, $user) {
            $locked = KitchenOrder::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $items = KitchenOrderItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->where('kitchen_order_id', $locked->id)
                ->where('kitchen_status', '!=', 'cancelled')
                ->whereNull('kot_ticket_id')
                ->orderBy('id')
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'No new items to send to the kitchen.']);
            }

            $sequence = ((int) $locked->kot_sequence) + 1;
            $businessId = (int) $context->businessId();
            $ticket = KitchenTicket::query()->create([
                'business_id' => $businessId,
                'branch_id' => $locked->branch_id,
                'kitchen_order_id' => $locked->id,
                'ticket_number' => $this->numbers->next($businessId, 'kot', 'KOT'),
                'sequence' => $sequence,
                'order_number' => $locked->order_number,
                'order_type' => $locked->order_type,
                'table_name' => $locked->table?->name,
                'waiter_name' => $locked->waiter?->name,
                'status' => 'pending',
                'notes' => $locked->notes,
                'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                KitchenTicketItem::query()->create([
                    'business_id' => $businessId,
                    'kitchen_ticket_id' => $ticket->id,
                    'kitchen_order_item_id' => $item->id,
                    'product_name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'modifiers' => $item->modifiers,
                    'notes' => $item->notes,
                    'status' => 'pending',
                ]);
                $item->kot_ticket_id = $ticket->id;
                $item->kitchen_status = 'pending';
                $item->save();
            }

            $locked->kot_sequence = $sequence;
            $locked->status = 'pending';
            if ($locked->fired_at === null) {
                $locked->fired_at = now();
            }
            $locked->updated_by = $user->id;
            $locked->save();

            $this->event($locked, 'kot_submitted', $user, [
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'sequence' => $sequence,
                'items' => $items->count(),
            ]);

            return $ticket->load(['items', 'order']);
        });
    }

    public function assignWaiter(TenantContext $context, KitchenOrder $order, User $user, ?int $waiterId, ?string $reason = null): KitchenOrder
    {
        if (! $order->isActive()) {
            throw ValidationException::withMessages(['order' => 'This order is closed.']);
        }
        $waiterId = $this->validatedWaiterId($context, (int) $order->branch_id, $waiterId);
        if ($waiterId === null) {
            throw ValidationException::withMessages(['waiter_id' => 'Select a waiter.']);
        }
        if ((int) $order->waiter_id === $waiterId) {
            return $order;
        }

        DB::transaction(function () use ($context, $order, $user, $waiterId, $reason) {
            WaiterAssignment::query()->create([
                'business_id' => $context->businessId(),
                'branch_id' => $order->branch_id,
                'kitchen_order_id' => $order->id,
                'from_waiter_id' => $order->waiter_id,
                'to_waiter_id' => $waiterId,
                'changed_by' => $user->id,
                'reason' => $reason,
            ]);
            $order->waiter_id = $waiterId;
            $order->updated_by = $user->id;
            $order->save();

            $waiterName = User::query()->find($waiterId)?->name;
            KitchenTicket::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->where('kitchen_order_id', $order->id)
                ->whereIn('status', ['pending', 'accepted', 'preparing'])
                ->update(['waiter_name' => $waiterName]);

            $this->event($order, 'waiter_changed', $user, ['from' => $order->getOriginal('waiter_id'), 'to' => $waiterId]);
        });

        return $order->fresh(['waiter']);
    }

    public function transferTable(TenantContext $context, KitchenOrder $order, User $user, int $targetTableId): KitchenOrder
    {
        if (! $order->isActive()) {
            throw ValidationException::withMessages(['order' => 'This order is closed.']);
        }
        if ($order->isBillLocked()) {
            throw ValidationException::withMessages(['order' => 'This order is already billed.']);
        }
        if ($order->restaurant_table_id === $targetTableId) {
            return $order;
        }
        $businessId = (int) $context->businessId();

        return DB::transaction(function () use ($businessId, $order, $user, $targetTableId) {
            $lockedOrder = KitchenOrder::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $target = RestaurantTable::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('branch_id', $lockedOrder->branch_id)
                ->whereKey($targetTableId)
                ->lockForUpdate()
                ->first();
            if ($target === null || ! $target->is_active) {
                throw ValidationException::withMessages(['table' => 'Select a valid active table in the same branch.']);
            }
            if (in_array($target->status, ['out_of_service', 'cleaning', 'occupied', 'reserved'], true)) {
                throw ValidationException::withMessages(['table' => 'The target table is not available.']);
            }
            $targetActive = KitchenOrder::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('restaurant_table_id', $target->id)
                ->whereNotIn('status', ['completed', 'cancelled', 'merged'])
                ->whereNull('merged_into_order_id')
                ->exists();
            if ($targetActive) {
                throw ValidationException::withMessages(['table' => 'The target table already has an active order.']);
            }

            $oldTableId = $lockedOrder->restaurant_table_id;
            $lockedOrder->restaurant_table_id = $target->id;
            $lockedOrder->order_type = 'dine_in';
            $lockedOrder->updated_by = $user->id;
            $lockedOrder->save();
            $target->status = RestaurantTable::STATUS_OCCUPIED;
            $target->save();

            if ($oldTableId) {
                $otherActive = KitchenOrder::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('restaurant_table_id', $oldTableId)
                    ->whereKeyNot($lockedOrder->id)
                    ->whereNotIn('status', ['completed', 'cancelled', 'merged'])
                    ->whereNull('merged_into_order_id')
                    ->exists();
                if (! $otherActive) {
                    RestaurantTable::query()->withoutGlobalScope('business')
                        ->where('business_id', $businessId)->whereKey($oldTableId)
                        ->update(['status' => RestaurantTable::STATUS_AVAILABLE]);
                }
            }

            $this->event($lockedOrder, 'table_transferred', $user, ['from_table_id' => $oldTableId, 'to_table_id' => $target->id]);

            return $lockedOrder->fresh(['table', 'waiter', 'orderItems']);
        });
    }

    public function mergeOrders(TenantContext $context, KitchenOrder $source, KitchenOrder $target, User $user): KitchenOrder
    {
        if ($source->id === $target->id) {
            throw ValidationException::withMessages(['order' => 'Select two different orders to merge.']);
        }
        foreach ([$source, $target] as $order) {
            if (! $order->isActive()) {
                throw ValidationException::withMessages(['order' => 'Both orders must be active.']);
            }
            if ($order->isBillLocked()) {
                throw ValidationException::withMessages(['order' => 'Billed orders cannot be merged.']);
            }
        }
        if ((int) $source->branch_id !== (int) $target->branch_id) {
            throw ValidationException::withMessages(['order' => 'Orders must belong to the same branch.']);
        }

        $businessId = (int) $context->businessId();

        return DB::transaction(function () use ($businessId, $source, $target, $user) {
            $sourceLocked = KitchenOrder::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $targetLocked = KitchenOrder::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->whereKey($target->id)->lockForUpdate()->firstOrFail();

            KitchenOrderItem::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('kitchen_order_id', $sourceLocked->id)
                ->update(['kitchen_order_id' => $targetLocked->id]);

            KitchenTicket::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('kitchen_order_id', $sourceLocked->id)
                ->update(['kitchen_order_id' => $targetLocked->id, 'order_number' => $targetLocked->order_number]);

            $sourceTableId = $sourceLocked->restaurant_table_id;
            $sourceLocked->status = 'merged';
            $sourceLocked->merged_into_order_id = $targetLocked->id;
            $sourceLocked->completed_at = now();
            $sourceLocked->updated_by = $user->id;
            $sourceLocked->save();

            if ($sourceTableId) {
                RestaurantTable::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)->whereKey($sourceTableId)
                    ->update(['status' => RestaurantTable::STATUS_AVAILABLE]);
            }

            if (! $targetLocked->restaurant_table_id && $sourceTableId) {
                $targetLocked->restaurant_table_id = $sourceTableId;
                RestaurantTable::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)->whereKey($sourceTableId)
                    ->update(['status' => RestaurantTable::STATUS_OCCUPIED]);
            }

            $targetLocked->save();
            $this->event($sourceLocked, 'merged_into', $user, ['target_order_id' => $targetLocked->id]);
            $this->event($targetLocked, 'order_merged', $user, ['source_order_id' => $sourceLocked->id]);
            $this->recalculateTotals($targetLocked->fresh());

            return $targetLocked->fresh(['table', 'waiter', 'orderItems']);
        });
    }

    public function cancelOrder(TenantContext $context, KitchenOrder $order, User $user, ?string $reason = null): KitchenOrder
    {
        if (! $order->isActive()) {
            throw ValidationException::withMessages(['order' => 'This order is already closed.']);
        }
        if ($order->isBillLocked()) {
            throw ValidationException::withMessages(['order' => 'Finalized bills cannot be cancelled.']);
        }
        if (in_array($order->status, ['served', 'completed'], true)) {
            throw ValidationException::withMessages(['order' => 'Served orders cannot be cancelled.']);
        }

        DB::transaction(function () use ($context, $order, $user, $reason) {
            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->cancellation_reason = $reason;
            $order->completed_at = now();
            $order->updated_by = $user->id;
            $order->save();

            KitchenTicket::query()->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->where('kitchen_order_id', $order->id)
                ->whereNotIn('status', ['served', 'cancelled'])
                ->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $user->id,
                    'cancelled_at' => now(),
                    'cancel_reason' => $reason,
                ]);

            KitchenOrderItem::query()->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->where('kitchen_order_id', $order->id)
                ->where('kitchen_status', '!=', 'cancelled')
                ->update(['kitchen_status' => 'cancelled']);

            KitchenTicketItem::query()->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->whereIn('kitchen_ticket_id', KitchenTicket::query()->withoutGlobalScope('business')
                    ->where('business_id', $context->businessId())
                    ->where('kitchen_order_id', $order->id)->pluck('id'))
                ->whereNotIn('status', ['served', 'cancelled'])
                ->update(['status' => 'cancelled']);

            if ($order->restaurant_table_id) {
                RestaurantTable::query()->withoutGlobalScope('business')
                    ->where('business_id', $context->businessId())
                    ->whereKey($order->restaurant_table_id)
                    ->update(['status' => RestaurantTable::STATUS_AVAILABLE]);
            }

            $this->event($order, 'cancelled', $user, ['reason' => $reason]);
        });

        return $order->fresh();
    }

    public function recalculateTotals(KitchenOrder $order): array
    {
        $items = KitchenOrderItem::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('kitchen_order_id', $order->id)
            ->where('kitchen_status', '!=', 'cancelled')
            ->get();

        $subtotal = '0.00';
        $discount = '0.00';
        $tax = '0.00';
        foreach ($items as $item) {
            $unit = bcadd((string) $item->unit_price, $item->modifierTotal(), 2);
            $gross = bcmul($unit, (string) $item->quantity, 2);
            $subtotal = bcadd($subtotal, $gross, 2);
            $discount = bcadd($discount, (string) $item->discount_amount, 2);
            $tax = bcadd($tax, $item->taxAmount(), 2);
        }

        $settings = $this->settings((int) $order->business_id);
        $rate = ($settings?->service_charge_enabled ?? false)
            ? number_format((float) $settings->service_charge_rate, 2, '.', '')
            : '0.00';
        $base = bcsub($subtotal, $discount, 2);
        $service = bccomp($rate, '0', 2) > 0
            ? bcadd(bcdiv(bcmul($base, $rate, 6), '100', 6), '0.005', 2)
            : '0.00';
        $service = bcadd($service, '0', 2);
        $delivery = (string) ($order->delivery_fee ?? '0.00');
        $total = bcadd(bcsub(bcadd($subtotal, $tax, 2), $discount, 2), bcadd($service, $delivery, 2), 2);
        $paid = (string) ($order->paid_total ?? '0.00');
        $due = bcsub($total, $paid, 2);
        if (bccomp($due, '0', 2) < 0) {
            $due = '0.00';
        }

        $order->subtotal = $subtotal;
        $order->discount_total = $discount;
        $order->service_charge_rate = $rate;
        $order->service_charge_amount = $service;
        $order->tax_total = $tax;
        $order->total = $total;
        $order->due_total = $due;
        $order->save();

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'service_charge_rate' => $rate,
            'service_charge_amount' => $service,
            'tax_total' => $tax,
            'delivery_fee' => $delivery,
            'total' => $total,
        ];
    }

    public function releaseTable(TenantContext $context, RestaurantTable $table, User $user): void
    {
        $active = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('restaurant_table_id', $table->id)
            ->whereNotIn('status', ['completed', 'cancelled', 'merged'])
            ->whereNull('merged_into_order_id')
            ->exists();
        if ($active) {
            throw ValidationException::withMessages(['table' => 'Complete or cancel the active order before releasing this table.']);
        }
        $table->status = RestaurantTable::STATUS_AVAILABLE;
        $table->reserved_at = null;
        $table->reservation_note = null;
        $table->save();
        $this->eventForTable($context, $table, 'table_released', $user);
    }

    public function event(KitchenOrder $order, string $type, ?User $user, array $meta = []): void
    {
        RestaurantOrderEvent::query()->create([
            'business_id' => $order->business_id,
            'branch_id' => $order->branch_id,
            'kitchen_order_id' => $order->id,
            'type' => $type,
            'user_id' => $user?->id,
            'meta' => $meta,
        ]);
    }

    private function eventForTable(TenantContext $context, RestaurantTable $table, string $type, User $user): void
    {
        \App\Models\RestaurantOrderEvent::query()->create([
            'business_id' => $context->businessId(),
            'branch_id' => $table->branch_id,
            'kitchen_order_id' => 0,
            'type' => $type,
            'user_id' => $user->id,
            'meta' => ['table_id' => $table->id, 'name' => $table->name],
        ]);
    }

    private function validatedWaiterId(TenantContext $context, int $branchId, mixed $waiterId): ?int
    {
        if ($waiterId === null || $waiterId === '') {
            return null;
        }
        $id = (int) $waiterId;
        $allowed = $this->access->waiters($context, $branchId)->pluck('id')->map(fn ($v) => (int) $v)->all();
        if (! in_array($id, $allowed, true)) {
            throw ValidationException::withMessages(['waiter_id' => 'Select a waiter who belongs to this branch.']);
        }

        return $id;
    }

    private function settings(int $businessId): ?BusinessSetting
    {
        return BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)->first();
    }
}
