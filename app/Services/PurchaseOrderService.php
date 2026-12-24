<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ProductBatch;
use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates purchase orders and receives them.
 * Receiving a purchase order adds the ordered quantities to branch stock.
 */
class PurchaseOrderService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly InvoiceNumberService $numbers,
        private readonly ModuleAccessService $moduleAccess,
    ) {
    }

    /**
     * @param  array<int, array{product_id: int, product_name: string, sku: string, unit: string, quantity: float, unit_cost: float}>  $lines
     */
    public function create(int $businessId, int $branchId, User $user, ?int $supplierId, ?string $note, array $lines): PurchaseOrder
    {
        $lines = $this->normaliseLines($lines);

        return DB::transaction(function () use ($businessId, $branchId, $user, $supplierId, $note, $lines) {
            $order = new PurchaseOrder([
                'branch_id' => $branchId,
                'supplier_id' => $supplierId,
                'user_id' => $user->id,
                'po_number' => $this->numbers->next($businessId, 'purchase', 'PO'),
                'status' => PurchaseOrder::STATUS_DRAFT,
                'total' => number_format($this->total($lines), 2, '.', ''),
                'note' => $note,
            ]);
            $order->business_id = $businessId;
            $order->save();

            $this->saveLines($businessId, $order, $lines);

            return $order;
        });
    }

    /**
     * @param  array<int, array{product_id: int, product_name: string, sku: string, unit: string, quantity: float, unit_cost: float}>  $lines
     */
    public function update(PurchaseOrder $order, ?int $supplierId, ?string $note, array $lines): void
    {
        $lines = $this->normaliseLines($lines);

        DB::transaction(function () use ($order, $supplierId, $note, $lines) {
            $locked = $this->lock($order);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'order' => 'Only draft purchase orders can be changed.',
                ]);
            }

            $businessId = (int) $locked->business_id;

            PurchaseOrderItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('purchase_order_id', $locked->id)
                ->delete();

            $this->saveLines($businessId, $locked, $lines);

            $locked->supplier_id = $supplierId;
            $locked->note = $note;
            $locked->total = number_format($this->total($lines), 2, '.', '');
            $locked->save();
        });
    }

    /**
     * Receive goods for a purchase order.
     *
     * @param  array<int, mixed>  $quantities  purchase_order_item_id => quantity received now.
     *                                         When empty, every remaining quantity is received.
     */
    public function receive(PurchaseOrder $order, User $user, array $quantities = []): void
    {
        DB::transaction(function () use ($order, $user, $quantities) {
            $locked = $this->lock($order);

            if (! $locked->canReceive()) {
                throw ValidationException::withMessages([
                    'order' => 'Only draft or partially received purchase orders can receive more goods.',
                ]);
            }

            $businessId = (int) $locked->business_id;
            $items = PurchaseOrderItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('purchase_order_id', $locked->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'Add at least one item before you receive this purchase order.',
                ]);
            }

            $plan = [];

            if ($quantities === []) {
                // No quantities given: receive all remaining goods.
                foreach ($items as $item) {
                    $remaining = $item->remainingQuantity();

                    if (bccomp($remaining, '0', 3) > 0) {
                        $plan[] = ['item' => $item, 'quantity' => $remaining];
                    }
                }

                if ($plan === []) {
                    throw ValidationException::withMessages([
                        'order' => 'Every item of this purchase order is already received.',
                    ]);
                }
            } else {
                foreach ($quantities as $itemId => $rawQuantity) {
                    $quantity = round((float) $rawQuantity, 3);

                    if ($quantity <= 0) {
                        continue;
                    }

                    $item = $items->get((int) $itemId);

                    if ($item === null) {
                        throw ValidationException::withMessages([
                            'items' => 'A selected item is not part of this purchase order.',
                        ]);
                    }

                    $remaining = $item->remainingQuantity();

                    if (bccomp(number_format($quantity, 3, '.', ''), $remaining, 3) > 0) {
                        $left = rtrim(rtrim($remaining, '0'), '.');

                        throw ValidationException::withMessages([
                            'items' => 'Cannot receive more than the remaining quantity of '.$item->product_name.'. Remaining: '.$left.'.',
                        ]);
                    }

                    $plan[] = ['item' => $item, 'quantity' => number_format($quantity, 3, '.', '')];
                }

                if ($plan === []) {
                    throw ValidationException::withMessages([
                        'items' => 'Enter a received quantity more than zero for at least one item.',
                    ]);
                }
            }

            foreach ($plan as $entry) {
                /** @var PurchaseOrderItem $item */
                $item = $entry['item'];
                $quantity = $entry['quantity'];

                $business = Business::query()->find($businessId);
                $groceryEnabled = $business !== null && $this->moduleAccess->allowsBusinessModule($business, 'grocery');

                if ($groceryEnabled && $item->expiry_date === null) {
                    throw ValidationException::withMessages([
                        'items' => 'An expiry date is required when receiving a grocery product: '.$item->product_name.'.',
                    ]);
                }

                $this->stock->change(
                    $businessId,
                    (int) $locked->branch_id,
                    (int) $item->product_id,
                    '+'.$quantity,
                    'purchase',
                    [
                        'user_id' => $user->id,
                        'reference_type' => 'purchase_order',
                        'reference_id' => $locked->id,
                        'reason' => 'Purchase order '.$locked->po_number,
                        'product_name' => $item->product_name,
                        'unit' => $item->unit,
                    ]
                );

                $item->received_quantity = bcadd((string) $item->received_quantity, $quantity, 3);
                $item->save();

                // Variant stock (clothing module) via shared ledger.
                if ($item->variant_id !== null) {
                    $variantId = ProductVariant::canonicalId((int) $item->variant_id);
                    $variant = ProductVariant::query()
                        ->withoutGlobalScope('business')
                        ->where('business_id', $businessId)
                        ->whereKey($variantId)
                        ->first();

                    if ($variant !== null) {
                        $this->stock->changeVariant(
                            $businessId,
                            (int) $locked->branch_id,
                            (int) $variant->id,
                            '+'.number_format((float) $quantity, 3, '.', ''),
                            'purchase',
                            [
                                'user_id' => $user->id,
                                'reference_type' => 'purchase_order',
                                'reference_id' => $locked->id,
                                'product_id' => $item->product_id,
                                'product_name' => $item->product_name,
                                'unit' => $item->unit,
                            ]
                        );
                    }
                }

                // Batch (grocery module).
                if ($groceryEnabled) {
                    $batch = new ProductBatch([
                        'product_id' => $item->product_id,
                        'branch_id' => (int) $locked->branch_id,
                        'batch_number' => $item->batch_number,
                        'expiry_date' => $item->expiry_date,
                        'quantity' => $quantity,
                        'received_quantity' => $quantity,
                        'cost_price' => $item->unit_cost,
                        'purchase_order_id' => $locked->id,
                        'purchase_reference' => $locked->po_number,
                        'supplier_id' => $locked->supplier_id,
                    ]);
                    $batch->business_id = $businessId;
                    $batch->save();
                }
            }

            $allReceived = true;

            foreach ($items as $item) {
                if (bccomp($item->remainingQuantity(), '0', 3) > 0) {
                    $allReceived = false;
                    break;
                }
            }

            $locked->status = $allReceived
                ? PurchaseOrder::STATUS_RECEIVED
                : PurchaseOrder::STATUS_PARTIALLY_RECEIVED;
            $locked->received_by = $user->id;
            $locked->received_at = now();
            $locked->save();
        });
    }

    public function cancel(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = $this->lock($order);

            if (! $locked->canCancel()) {
                throw ValidationException::withMessages([
                    'order' => 'Only draft or partially received purchase orders can be cancelled.',
                ]);
            }

            $locked->status = PurchaseOrder::STATUS_CANCELLED;
            $locked->save();
        });
    }

    public function delete(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = $this->lock($order);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'order' => 'Only draft purchase orders can be deleted. Cancel received orders instead.',
                ]);
            }

            PurchaseOrderItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $locked->business_id)
                ->where('purchase_order_id', $locked->id)
                ->delete();

            $locked->delete();
        });
    }

    private function lock(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->whereKey($order->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @param  array<int, array{product_id: int, product_name: string, sku: string, unit: string, quantity: float, unit_cost: float}>  $lines
     * @return array<int, array{product_id: int, product_name: string, sku: string, unit: string, quantity: float, unit_cost: float, line_total: float}>
     */
    private function normaliseLines(array $lines): array
    {
        if ($lines === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one item to the purchase order.',
            ]);
        }

        return array_map(function (array $line) {
            $line['line_total'] = bcmul((string) $line['quantity'], (string) $line['unit_cost'], 2);

            return $line;
        }, $lines);
    }

    /**
     * @param  array<int, array{line_total: float}>  $lines
     */
    private function total(array $lines): string
    {
        $sum = '0.00';
        foreach ($lines as $line) {
            $sum = bcadd($sum, (string) ($line['line_total'] ?? 0), 2);
        }
        return $sum;
    }

    /**
     * @param  array<int, array{product_id: int, product_name: string, sku: string, unit: string, quantity: float, unit_cost: float, line_total: float}>  $lines
     */
    private function saveLines(int $businessId, PurchaseOrder $order, array $lines): void
    {
        foreach ($lines as $line) {
            $item = new PurchaseOrderItem([
                'purchase_order_id' => $order->id,
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'] ?? null,
                'product_name' => $line['product_name'],
                'sku' => $line['sku'],
                'unit' => $line['unit'],
                'quantity' => number_format($line['quantity'], 3, '.', ''),
                'unit_cost' => number_format($line['unit_cost'], 2, '.', ''),
                'line_total' => number_format($line['line_total'], 2, '.', ''),
                'batch_number' => $line['batch_number'] ?? null,
                'expiry_date' => $line['expiry_date'] ?? null,
            ]);
            $item->business_id = $businessId;
            $item->save();
        }
    }
}
