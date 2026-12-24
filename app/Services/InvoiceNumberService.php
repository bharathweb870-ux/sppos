<?php

namespace App\Services;

use App\Models\InvoiceSequence;
use Illuminate\Support\Facades\DB;

/**
 * Gives each business its own document numbers: invoices, returns and refunds.
 */
class InvoiceNumberService
{
    public function next(int $businessId, string $type, string $prefix): string
    {
        return DB::transaction(function () use ($businessId, $type, $prefix) {
            $sequence = InvoiceSequence::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('type', $type)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                $sequence = new InvoiceSequence(['type' => $type, 'next_number' => 1]);
                $sequence->business_id = $businessId;
                $sequence->save();

                $sequence = InvoiceSequence::query()
                    ->withoutGlobalScope('business')
                    ->whereKey($sequence->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $number = (int) $sequence->next_number;
            $sequence->next_number = $number + 1;
            $sequence->save();

            return strtoupper($prefix).'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
        });
    }
}
