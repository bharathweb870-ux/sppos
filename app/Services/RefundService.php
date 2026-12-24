<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\Customer;
use App\Models\ProductBatch;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use App\Models\Refund;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatchAllocation;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a return and refund for a completed sale.
 * Refunds never edit the original sale lines. They add return and refund rows
 * and update the sale status and refunded total.
 * On credit sales, the returned value first reduces the due balance and the
 * customer outstanding balance. Only the rest is paid back as a refund.
 */
class RefundService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly InvoiceNumberService $numbers,
        private readonly CashRegisterService $registers,
    ) {
    }

    /**
     * @param  array<int, mixed>  $quantities  sale_item_id => quantity to return
     */
    public function refund(
        Sale $sale,
        User $user,
        array $quantities,
        string $method,
        bool $restock,
        ?string $reason,
    ): SaleReturn {
        if (! array_key_exists($method, Sale::PAYMENT_METHODS)) {
            throw ValidationException::withMessages(['method' => 'Select a valid refund method.']);
        }

        return DB::transaction(function () use ($sale, $user, $quantities, $method, $restock, $reason) {
            $businessId = (int) $sale->business_id;
            $sale = Sale::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            $customer = null;

            if ($sale->customer_id !== null) {
                $customer = Customer::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->whereKey($sale->customer_id)
                    ->lockForUpdate()
                    ->first();
            }

            $items = SaleItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('sale_id', $sale->id)
                ->get()
                ->keyBy('id');

            $returnedQty = ReturnItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->whereIn('sale_item_id', $items->keys())
                ->selectRaw('sale_item_id, SUM(quantity) as total_qty, SUM(line_total) as total_amount')
                ->groupBy('sale_item_id')
                ->get()
                ->keyBy('sale_item_id');

            $lines = [];

            foreach ($quantities as $saleItemId => $rawQuantity) {
                $quantity = round((float) $rawQuantity, 3);

                if ($quantity <= 0) {
                    continue;
                }

                $item = $items->get((int) $saleItemId);

                if ($item === null) {
                    throw ValidationException::withMessages([
                        'items' => 'A selected item is not part of this sale.',
                    ]);
                }

                $previous = $returnedQty->get($item->id);
                $alreadyQty = $previous ? (string) $previous->total_qty : '0.000';
                $alreadyAmount = $previous ? (string) $previous->total_amount : '0.00';
                $remainingQty = number_format((float) $item->quantity - (float) $alreadyQty, 3, '.', '');

                if (bccomp(number_format($quantity, 3, '.', ''), $remainingQty, 3) > 0 && bccomp(number_format($quantity, 3, '.', ''), bcadd($remainingQty, '0.001', 3), 3) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Cannot return more than the remaining quantity of '.$item->product_name.'.',
                    ]);
                }

                $remainingAmount = bcsub((string) $item->line_total, $alreadyAmount, 2);

                if (bccomp(number_format($quantity, 3, '.', ''), bcsub($remainingQty, '0.001', 3), 3) >= 0) {
                    // Returning the last units of a line refunds the exact remaining amount.
                    $lineRefund = $remainingAmount;
                } else {
                    $lineRefund = bcdiv(bcmul((string) $item->line_total, number_format($quantity, 3, '.', ''), 6), (string) $item->quantity, 2);
                }

                if (bccomp($lineRefund, '0', 2) < 0) {
                    $lineRefund = '0.00';
                }
                if (bccomp($lineRefund, $remainingAmount, 2) > 0) {
                    $lineRefund = $remainingAmount;
                }

                $lines[] = [
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'unit' => $item->unit,
                    'quantity' => $quantity,
                    'line_total' => $lineRefund,
                ];
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['items' => 'Select at least one item and quantity to return.']);
            }

            $returnTotal = '0.00';
            foreach ($lines as $line) {
                $returnTotal = bcadd($returnTotal, (string) $line['line_total'], 2);
            }

            if (bccomp($returnTotal, '0', 2) <= 0) {
                throw ValidationException::withMessages(['refund' => 'There is no amount to refund for these items.']);
            }

            // Returned value first cancels the unpaid due of the sale.
            $dueCandidate = bccomp($returnTotal, (string) $sale->due_total, 2) < 0 ? $returnTotal : (string) $sale->due_total;
            if (bccomp($dueCandidate, '0', 2) < 0) {
                $dueCandidate = '0.00';
            }
            $dueReduction = bcadd($dueCandidate, '0', 2);
            $totalRefund = bcsub($returnTotal, $dueReduction, 2);
            $paidRemaining = bcsub((string) $sale->paid_total, (string) $sale->refunded_total, 2);

            if (bccomp($totalRefund, bcadd($paidRemaining, '0.001', 2), 2) > 0) {
                throw ValidationException::withMessages([
                    'refund' => 'The refund amount is more than the paid amount of this sale.',
                ]);
            }

            $session = null;

            if ($method === 'cash' && bccomp($totalRefund, '0.001', 2) > 0) {
                $session = $this->registers->openSessionFor($businessId, (int) $sale->branch_id, $user->id);

                if ($session === null) {
                    throw ValidationException::withMessages([
                        'method' => 'Open a cash register session before you refund cash.',
                    ]);
                }
            }

            $returnNumber = $this->numbers->next($businessId, 'return', 'RET');

            $return = new SaleReturn([
                'branch_id' => $sale->branch_id,
                'sale_id' => $sale->id,
                'customer_id' => $sale->customer_id,
                'user_id' => $user->id,
                'return_number' => $returnNumber,
                'total' => number_format($returnTotal, 2, '.', ''),
                'reason' => $reason,
                'restocked' => $restock,
                'returned_at' => now(),
            ]);
            $return->business_id = $businessId;
            $return->save();

            foreach ($lines as $line) {
                $returnItem = new ReturnItem([
                    'return_id' => $return->id,
                    'sale_item_id' => $line['sale_item_id'],
                    'product_id' => $line['product_id'],
                    'product_name' => $line['product_name'],
                    'quantity' => number_format($line['quantity'], 3, '.', ''),
                    'line_total' => number_format($line['line_total'], 2, '.', ''),
                ]);
                $returnItem->business_id = $businessId;
                $returnItem->save();

                if ($restock) {
                    $this->stock->change(
                        $businessId,
                        (int) $sale->branch_id,
                        (int) $line['product_id'],
                        '+'.number_format($line['quantity'], 3, '.', ''),
                        'sale_return',
                        [
                            'user_id' => $user->id,
                            'reference_type' => 'return',
                            'reference_id' => $return->id,
                            'product_name' => $line['product_name'],
                            'unit' => $line['unit'] ?? null,
                        ]
                    );

                    // Variant stock reversal via shared ledger.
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
                                (int) $sale->branch_id,
                                (int) $variant->id,
                                '+'.number_format((float) $line['quantity'], 3, '.', ''),
                                'sale_return',
                                [
                                    'user_id' => $user->id,
                                    'reference_type' => 'return',
                                    'reference_id' => $return->id,
                                    'product_id' => $item->product_id,
                                    'product_name' => $line['product_name'],
                                    'unit' => $line['unit'] ?? null,
                                ]
                            );
                        }
                    }

                    // Batch (FEFO) reversal using recorded allocations.
                    $allocations = SaleItemBatchAllocation::query()
                        ->withoutGlobalScope('business')
                        ->where('business_id', $businessId)
                        ->where('sale_item_id', $item->id)
                        ->get();

                                            if ($allocations->isNotEmpty() && bccomp((string) $item->quantity, '0', 3) > 0) {
                        $ratio = bcdiv(number_format((float) $line['quantity'], 3, '.', ''), (string) $item->quantity, 6);

                        foreach ($allocations as $allocation) {
                            $batch = ProductBatch::query()
                                ->withoutGlobalScope('business')
                                ->where('business_id', $businessId)
                                ->whereKey((int) $allocation->product_batch_id)
                                ->lockForUpdate()
                                ->first();

                            if ($batch !== null) {
                                $restore = bcmul((string) $allocation->quantity, $ratio, 3);
                                $batch->quantity = bcadd((string) $batch->quantity, $restore, 3);
                                $batch->save();
                            }
                        }
                    } elseif ($allocations->isEmpty()) {
                        \Log::info('Refund restocked product-level only because no batch allocations exist.', [
                            'sale_id' => $sale->id,
                            'sale_item_id' => $item->id,
                        ]);
                    }

                    // Serial reversal.
                    $serialIds = is_array($item->serial_ids) ? $item->serial_ids : [];
                    $returnQty = (int) round((float) $line['quantity']);
                    $toRestore = array_slice($serialIds, 0, max(0, $returnQty));

                    foreach ($toRestore as $sid) {
                        $serial = ProductSerial::query()
                            ->withoutGlobalScope('business')
                            ->where('business_id', $businessId)
                            ->where('branch_id', (int) $sale->branch_id)
                            ->whereKey((int) $sid)
                            ->first();

                        if ($serial !== null) {
                            $serial->status = ProductSerial::STATUS_IN_STOCK;
                            $serial->sale_id = null;
                            $serial->sold_at = null;
                            $serial->save();
                        }
                    }
                }
            }

            // No refund row or cash movement when the return only cancels due.
            if (bccomp($totalRefund, '0.001', 2) > 0) {
                $refundNumber = $this->numbers->next($businessId, 'refund', 'REF');

                $refund = new Refund([
                    'return_id' => $return->id,
                    'sale_id' => $sale->id,
                    'user_id' => $user->id,
                    'refund_number' => $refundNumber,
                    'method' => $method,
                    'amount' => number_format($totalRefund, 2, '.', ''),
                    'refunded_at' => now(),
                ]);
                $refund->business_id = $businessId;
                $refund->save();

                if ($method === 'cash' && $session !== null) {
                    $movement = new CashMovement([
                        'branch_id' => $sale->branch_id,
                        'cash_register_session_id' => $session->id,
                        'user_id' => $user->id,
                        'type' => CashMovement::TYPE_REFUND,
                        'amount' => number_format(-$totalRefund, 2, '.', ''),
                        'reference_type' => 'return',
                        'reference_id' => $return->id,
                        'note' => 'Refund '.$refundNumber.' for '.$sale->invoice_number,
                    ]);
                    $movement->business_id = $businessId;
                    $movement->save();
                }
            }

            if (bccomp($dueReduction, '0.001', 2) > 0) {
                $sale->due_total = bcsub((string) $sale->due_total, $dueReduction, 2);
                if (bccomp($sale->due_total, '0', 2) < 0) {
                    $sale->due_total = '0.00';
                }

                if ($customer !== null) {
                    $customer->outstanding_balance = bcsub((string) $customer->outstanding_balance, $dueReduction, 2);
                    if (bccomp($customer->outstanding_balance, '0', 2) < 0) {
                        $customer->outstanding_balance = '0.00';
                    }
                    $customer->save();
                }
            }

            $sale->refunded_total = bcadd((string) $sale->refunded_total, $totalRefund, 2);

            // The sale is fully refunded when the returned value covers the sale total.
            $returnedValue = DB::table('returns')
                ->where('business_id', $businessId)
                ->where('sale_id', $sale->id)
                ->sum('total');
            $sale->status = bccomp((string) $returnedValue, bcsub((string) $sale->total, '0.001', 2), 2) >= 0
                ? Sale::STATUS_REFUNDED
                : Sale::STATUS_PARTIALLY_REFUNDED;
            $sale->save();

            return $return;
        });
    }
}
