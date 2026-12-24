<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\RentalAgreement;
use App\Models\RentalAsset;
use App\Models\RentalAssetCategory;
use App\Models\RentalBooking;
use App\Models\RentalReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RentalService
{
    public function createCategory(Business $business, string $name, ?string $description = null): RentalAssetCategory
    {
        $c = new RentalAssetCategory(['name' => $name, 'description' => $description]);
        $c->business_id = $business->id;
        $c->save();
        return $c;
    }

    public function createAsset(Business $business, array $data): RentalAsset
    {
        if (! empty($data['category_id'])) {
            $categoryOk = RentalAssetCategory::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->whereKey((int) $data['category_id'])->exists();
            if (! $categoryOk) {
                throw ValidationException::withMessages(['category_id' => 'Select a valid asset category.']);
            }
        }

        if (! empty($data['branch_id'])) {
            $branchOk = Branch::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->whereKey((int) $data['branch_id'])->exists();
            if (! $branchOk) {
                throw ValidationException::withMessages(['branch_id' => 'Select a valid branch.']);
            }
        }

        $a = new RentalAsset([
            'branch_id' => $data['branch_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'asset_code' => $data['asset_code'],
            'name' => $data['name'],
            'serial_number' => $data['serial_number'] ?? null,
            'description' => $data['description'] ?? null,
            'hourly_rate' => number_format((float) ($data['hourly_rate'] ?? 0), 2, '.', ''),
            'daily_rate' => number_format((float) ($data['daily_rate'] ?? 0), 2, '.', ''),
            'weekly_rate' => number_format((float) ($data['weekly_rate'] ?? 0), 2, '.', ''),
            'monthly_rate' => number_format((float) ($data['monthly_rate'] ?? 0), 2, '.', ''),
            'deposit_amount' => number_format((float) ($data['deposit_amount'] ?? 0), 2, '.', ''),
            'status' => $data['status'] ?? 'available',
            'notes' => $data['notes'] ?? null,
        ]);
        $a->business_id = $business->id;
        $a->save();
        return $a;
    }

    public function book(Business $business, Branch $branch, User $user, array $data): RentalBooking
    {
        return DB::transaction(function () use ($business, $branch, $user, $data) {
            $assetId = (int) $data['rental_asset_id'];
            $asset = RentalAsset::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->whereKey($assetId)->first();
            if ($asset === null) {
                throw ValidationException::withMessages(['rental_asset_id' => 'Select a valid rental asset.']);
            }
            if ($asset->status !== 'available') {
                throw ValidationException::withMessages(['rental_asset_id' => 'This asset is not available for booking.']);
            }

            if (! empty($data['customer_id'])) {
                $customerOk = Customer::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->id)->whereKey((int) $data['customer_id'])->exists();
                if (! $customerOk) {
                    throw ValidationException::withMessages(['customer_id' => 'Select a valid customer.']);
                }
            }

            $start = \Carbon\Carbon::parse($data['start_at']);
            $end = \Carbon\Carbon::parse($data['end_at']);

            // overlap check
            $overlap = RentalBooking::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('rental_asset_id', $assetId)
                ->whereIn('status', [RentalBooking::STATUS_RESERVED, RentalBooking::STATUS_CHECKED_OUT])
                ->where('start_at', '<', $end)
                ->where('end_at', '>', $start)
                ->lockForUpdate()
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['start_at' => 'Asset already booked for this period.']);
            }

            $rateType = $data['rate_type'] ?? 'daily';
            $rate = number_format((float) ($data['rate'] ?? 0), 2, '.', '');
            $qty = (int) ($data['quantity'] ?? 1);
            $total = bcmul($rate, (string) $qty, 2);

            $booking = new RentalBooking([
                'branch_id' => $branch->id,
                'customer_id' => $data['customer_id'] ?? null,
                'rental_asset_id' => $assetId,
                'start_at' => $start,
                'end_at' => $end,
                'rate_type' => $rateType,
                'rate' => number_format($rate, 2, '.', ''),
                'quantity' => $qty,
                'rental_total' => number_format($total, 2, '.', ''),
                'deposit_amount' => number_format((float) ($data['deposit_amount'] ?? 0), 2, '.', ''),
                'paid_amount' => number_format((float) ($data['paid_amount'] ?? 0), 2, '.', ''),
                'status' => RentalBooking::STATUS_RESERVED,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $booking->business_id = $business->id;
            $booking->save();

            // agreement
            if (! empty($data['terms'])) {
                $ag = new RentalAgreement([
                    'rental_booking_id' => $booking->id,
                    'terms' => $data['terms'],
                ]);
                $ag->business_id = $business->id;
                $ag->save();
            }

            return $booking->fresh(['asset', 'customer']);
        });
    }

    public function checkout(RentalBooking $booking, User $user, ?string $conditionOut = null): RentalBooking
    {
        $booking->status = RentalBooking::STATUS_CHECKED_OUT;
        $booking->checked_out_at = now();
        $booking->save();

        $asset = $booking->asset;
        if ($asset) {
            $asset->status = 'rented';
            $asset->save();
        }
        return $booking->fresh();
    }

    public function processReturn(RentalBooking $booking, User $user, array $data): RentalReturn
    {
        return DB::transaction(function () use ($booking, $user, $data) {
            $returnedAt = isset($data['returned_at']) ? \Carbon\Carbon::parse($data['returned_at']) : now();
            $lateFee = number_format((float) ($data['late_fee'] ?? 0), 2, '.', '');
            $damage = number_format((float) ($data['damage_charges'] ?? 0), 2, '.', '');
            $depositRefund = number_format((float) ($data['deposit_refund'] ?? $booking->deposit_amount), 2, '.', '');

            // late fee auto-calc if returned after end_at
            if ($returnedAt->gt($booking->end_at) && bccomp($lateFee, '0', 2) === 0) {
                $hours = $returnedAt->diffInHours($booking->end_at);
                $dailyRate = (string) ($booking->asset?->daily_rate ?? 0);
                $lateFee = bcdiv(bcmul($dailyRate, (string) $hours, 6), '24', 2);
            }

            $finalTotal = bcadd(bcadd(bcsub((string) $booking->rental_total, $depositRefund, 2), $lateFee, 2), $damage, 2);
            if (bccomp($finalTotal, '0', 2) < 0) {
                $finalTotal = '0.00';
            }

            $ret = new RentalReturn([
                'rental_booking_id' => $booking->id,
                'returned_at' => $returnedAt,
                'condition_in' => $data['condition_in'] ?? null,
                'damage_charges' => number_format($damage, 2, '.', ''),
                'late_fee' => number_format($lateFee, 2, '.', ''),
                'deposit_refund' => number_format($depositRefund, 2, '.', ''),
                'final_total' => number_format($finalTotal, 2, '.', ''),
                'notes' => $data['notes'] ?? null,
                'processed_by' => $user->id,
            ]);
            $ret->business_id = $booking->business_id;
            $ret->save();

            $booking->status = RentalBooking::STATUS_RETURNED;
            $booking->returned_at = $returnedAt;
            $booking->save();

            $asset = $booking->asset;
            if ($asset) {
                $asset->status = 'available';
                $asset->save();
            }

            return $ret->fresh();
        });
    }

    public function cancel(RentalBooking $booking, User $user, string $reason): RentalBooking
    {
        $booking->status = RentalBooking::STATUS_CANCELLED;
        $booking->notes = trim(($booking->notes ?? '')."\nCancelled: ".$reason);
        $booking->save();
        $asset = $booking->asset;
        if ($asset && $asset->status === 'rented') {
            $asset->status = 'available';
            $asset->save();
        }
        return $booking->fresh();
    }
}
