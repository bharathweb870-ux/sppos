<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Multi-step warehouse stock transfer workflow.
 * Destination stock increases only when the transfer is received.
 */
class WarehouseTransferService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly InvoiceNumberService $numbers,
    ) {
    }

    /**
     * @param  array<int, array{product_id: int, quantity: string|float}>  $lines
     */
    public function create(Business $business, Warehouse $from, Warehouse $to, User $user, ?string $note, array $lines, ?bool $requiresApproval = null): WarehouseTransfer
    {
        if ((int) $from->business_id !== (int) $business->id || (int) $to->business_id !== (int) $business->id) {
            throw ValidationException::withMessages(['warehouse' => 'Transfer warehouses must belong to this business.']);
        }

        if ((int) $from->id === (int) $to->id) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Choose a different destination warehouse.']);
        }

        if (! $from->is_active || ! $to->is_active) {
            throw ValidationException::withMessages(['warehouse' => 'Stock can only move between active warehouses.']);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one product to transfer.']);
        }

        if ($requiresApproval === null) {
            $settings = $business->settings()->withoutGlobalScope('business')->first();
            $requiresApproval = (bool) ($settings?->require_transfer_approval ?? false);
        }

        return DB::transaction(function () use ($business, $from, $to, $user, $note, $lines, $requiresApproval) {
            $transfer = new WarehouseTransfer([
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'user_id' => $user->id,
                'transfer_number' => $this->numbers->next((int) $business->id, 'warehouse_transfer', 'WTR'),
                'status' => WarehouseTransfer::STATUS_DRAFT,
                'requires_approval' => (bool) $requiresApproval,
                'note' => $note,
            ]);
            $transfer->business_id = $business->id;
            $transfer->save();

            $seen = [];
            foreach ($lines as $line) {
                $productId = (int) ($line['product_id'] ?? 0);
                if (isset($seen[$productId])) {
                    throw ValidationException::withMessages(['items' => 'Each product can appear only once in a transfer.']);
                }
                $seen[$productId] = true;

                $product = Product::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->id)
                    ->whereKey($productId)
                    ->first();

                if ($product === null) {
                    throw ValidationException::withMessages(['items' => 'A selected product is not available in this business.']);
                }

                $qty = number_format((float) ($line['quantity'] ?? 0), 3, '.', '');
                if (bccomp($qty, '0', 3) <= 0) {
                    throw ValidationException::withMessages(['items' => 'Enter a quantity more than zero for '.$product->name.'.']);
                }

                $item = new WarehouseTransferItem([
                    'warehouse_transfer_id' => $transfer->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit' => $product->unit,
                    'quantity' => $qty,
                ]);
                $item->business_id = $business->id;
                $item->save();
            }

            return $transfer->load('items');
        });
    }

    public function submit(WarehouseTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            $locked = $this->lock($transfer);

            if ($locked->status !== WarehouseTransfer::STATUS_DRAFT) {
                throw ValidationException::withMessages(['transfer' => 'Only draft transfers can be submitted.']);
            }

            $locked->status = $locked->requires_approval
                ? WarehouseTransfer::STATUS_PENDING_APPROVAL
                : WarehouseTransfer::STATUS_APPROVED;
            $locked->save();
        });
    }

    public function approve(WarehouseTransfer $transfer, User $user): void
    {
        DB::transaction(function () use ($transfer, $user) {
            $locked = $this->lock($transfer);

            if (! in_array($locked->status, [WarehouseTransfer::STATUS_DRAFT, WarehouseTransfer::STATUS_PENDING_APPROVAL], true)) {
                throw ValidationException::withMessages(['transfer' => 'This transfer cannot be approved in its current status.']);
            }

            $locked->status = WarehouseTransfer::STATUS_APPROVED;
            $locked->approved_by = $user->id;
            $locked->approved_at = now();
            $locked->save();
        });
    }

    public function dispatch(WarehouseTransfer $transfer, User $user): void
    {
        DB::transaction(function () use ($transfer, $user) {
            $locked = $this->lock($transfer);

            if ($locked->status !== WarehouseTransfer::STATUS_APPROVED) {
                throw ValidationException::withMessages(['transfer' => 'Only approved transfers can be dispatched.']);
            }

            $locked->load('items');

            foreach ($locked->items as $item) {
                $quantity = (string) $item->quantity;

                $this->stock->changeWarehouse(
                    (int) $locked->business_id,
                    (int) $locked->from_warehouse_id,
                    (int) $item->product_id,
                    '-'.$quantity,
                    'warehouse_transfer_out',
                    [
                        'user_id' => $user->id,
                        'reference_type' => 'warehouse_transfer',
                        'reference_id' => $locked->id,
                        'reason' => 'Dispatch transfer '.$locked->transfer_number,
                        'product_name' => $item->product_name,
                        'unit' => $item->unit,
                    ]
                );

                $item->dispatched_quantity = $quantity;
                $item->save();
            }

            $locked->status = WarehouseTransfer::STATUS_DISPATCHED;
            $locked->dispatched_at = now();
            $locked->save();
        });
    }

    /**
     * @param  array<int, string|float>  $receivedQuantities  item id => received quantity (optional)
     */
    public function receive(WarehouseTransfer $transfer, User $user, array $receivedQuantities = []): void
    {
        DB::transaction(function () use ($transfer, $user, $receivedQuantities) {
            $locked = $this->lock($transfer);

            if ($locked->status !== WarehouseTransfer::STATUS_DISPATCHED) {
                throw ValidationException::withMessages(['transfer' => 'Only dispatched transfers can be received.']);
            }

            $locked->load('items');

            foreach ($locked->items as $item) {
                $dispatched = (string) $item->dispatched_quantity;
                $raw = array_key_exists($item->id, $receivedQuantities) ? $receivedQuantities[$item->id] : $dispatched;
                $received = number_format((float) ($raw === '' || $raw === null ? 0 : $raw), 3, '.', '');

                if (bccomp($received, '0', 3) < 0) {
                    throw ValidationException::withMessages(['received' => 'Received quantity cannot be negative.']);
                }

                if (bccomp($received, $dispatched, 3) > 0) {
                    throw ValidationException::withMessages(['received' => 'Received quantity cannot be more than the dispatched quantity for '.$item->product_name.'.']);
                }

                if (bccomp($received, '0', 3) > 0) {
                    $this->stock->changeWarehouse(
                        (int) $locked->business_id,
                        (int) $locked->to_warehouse_id,
                        (int) $item->product_id,
                        '+'.$received,
                        'warehouse_transfer_in',
                        [
                            'user_id' => $user->id,
                            'reference_type' => 'warehouse_transfer',
                            'reference_id' => $locked->id,
                            'reason' => 'Receive transfer '.$locked->transfer_number,
                            'product_name' => $item->product_name,
                            'unit' => $item->unit,
                        ]
                    );
                }

                $discrepancy = bcsub($dispatched, $received, 3);
                $item->received_quantity = $received;
                $item->discrepancy_quantity = $discrepancy;
                $item->save();
            }

            $locked->status = WarehouseTransfer::STATUS_RECEIVED;
            $locked->received_by = $user->id;
            $locked->received_at = now();
            $locked->save();
        });
    }

    public function complete(WarehouseTransfer $transfer, User $user): void
    {
        DB::transaction(function () use ($transfer) {
            $locked = $this->lock($transfer);

            if ($locked->status !== WarehouseTransfer::STATUS_RECEIVED) {
                throw ValidationException::withMessages(['transfer' => 'Only received transfers can be completed.']);
            }

            $locked->status = WarehouseTransfer::STATUS_COMPLETED;
            $locked->completed_at = now();
            $locked->save();
        });
    }

    public function cancel(WarehouseTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            $locked = $this->lock($transfer);

            if (! in_array($locked->status, [WarehouseTransfer::STATUS_DRAFT, WarehouseTransfer::STATUS_PENDING_APPROVAL], true)) {
                throw ValidationException::withMessages(['transfer' => 'Only draft or pending transfers can be cancelled.']);
            }

            $locked->status = WarehouseTransfer::STATUS_CANCELLED;
            $locked->save();
        });
    }

    private function lock(WarehouseTransfer $transfer): WarehouseTransfer
    {
        return WarehouseTransfer::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $transfer->business_id)
            ->whereKey($transfer->id)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
