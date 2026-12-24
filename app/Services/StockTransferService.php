<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves stock from one branch to another in one transaction.
 * Stock leaves the source branch and arrives at the target branch together.
 */
class StockTransferService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly InvoiceNumberService $numbers,
    ) {
    }

    /**
     * @param  array<int, array{product_id: int, product_name: string, sku: string, unit: string, quantity: float}>  $lines
     */
    public function transfer(int $businessId, Branch $from, Branch $to, User $user, ?string $note, array $lines): StockTransfer
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages([
                'to_branch_id' => 'Choose a different branch to send the stock to.',
            ]);
        }

        if (! $from->is_active || ! $to->is_active) {
            throw ValidationException::withMessages([
                'branch' => 'Stock can only move between active branches.',
            ]);
        }

        if ($lines === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product to transfer.',
            ]);
        }

        return DB::transaction(function () use ($businessId, $from, $to, $user, $note, $lines) {
            $transfer = new StockTransfer([
                'from_branch_id' => $from->id,
                'to_branch_id' => $to->id,
                'user_id' => $user->id,
                'transfer_number' => $this->numbers->next($businessId, 'stock_transfer', 'TRF'),
                'note' => $note,
                'transferred_at' => now(),
            ]);
            $transfer->business_id = $businessId;
            $transfer->save();

            foreach ($lines as $line) {
                $delta = number_format((float) $line['quantity'], 3, '.', '');

                $item = new StockTransferItem([
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $line['product_id'],
                    'product_name' => $line['product_name'],
                    'sku' => $line['sku'],
                    'unit' => $line['unit'],
                    'quantity' => $delta,
                ]);
                $item->business_id = $businessId;
                $item->save();

                $meta = [
                    'user_id' => $user->id,
                    'reference_type' => 'stock_transfer',
                    'reference_id' => $transfer->id,
                    'reason' => 'Transfer '.$transfer->transfer_number,
                    'product_name' => $line['product_name'],
                    'unit' => $line['unit'],
                ];

                $this->stock->change($businessId, $from->id, $line['product_id'], '-'.$delta, 'transfer_out', $meta);
                $this->stock->change($businessId, $to->id, $line['product_id'], '+'.$delta, 'transfer_in', $meta);
            }

            return $transfer;
        });
    }
}
