<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\PlatformPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayHereController extends Controller
{
    public function __construct(
        private readonly PlatformPaymentService $payments,
    ) {
    }

    public function notify(Request $request)
    {
        $data = $request->validate([
            'merchant_id' => ['required', 'string'],
            'order_id' => ['required', 'string'],
            'payment_id' => ['nullable', 'string'],
            'payhere_amount' => ['required', 'string'],
            'payhere_currency' => ['required', 'string'],
            'status_code' => ['required', 'string'],
            'md5sig' => ['required', 'string'],
        ]);

        if (! $this->payments->verifyPayHereSignature($data)) {
            return response('Invalid signature', 400);
        }

        if ($data['merchant_id'] !== (string) $this->payments->apiKey()) {
            return response('Invalid merchant', 400);
        }

        $payment = SubscriptionPayment::query()
            ->where('invoice_number', $data['order_id'])
            ->first();

        if ($payment === null) {
            return response('Unknown order', 404);
        }

        // Authoritative total includes tax, matching checkout.
        $business = \App\Models\Business::query()->withoutGlobalScope('business')->find($payment->business_id);
        $settings = $business !== null
            ? \App\Models\BusinessSetting::query()->withoutGlobalScope('business')->where('business_id', $business->id)->first()
            : null;
        $taxRate = ($settings !== null && $settings->tax_enabled) ? (string) $settings->default_tax_rate : '0';
        $base = (string) $payment->amount;
        $expectedAmount = bcadd($base, bcdiv(bcmul($base, $taxRate, 6), '100', 6), 6);
        $expectedAmount = number_format((float) $expectedAmount, 2, '.', '');
        $expectedCurrency = (string) $payment->currency;

        if ($data['payhere_amount'] !== $expectedAmount || strtoupper($data['payhere_currency']) !== strtoupper($expectedCurrency)) {
            return response('Amount or currency mismatch', 400);
        }

        try {
            DB::transaction(function () use ($data, $payment) {
                $lockedPayment = SubscriptionPayment::query()
                    ->whereKey($payment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedPayment->status === SubscriptionPayment::STATUS_PAID) {
                    return;
                }

                if ($data['status_code'] !== '2') {
                    if (in_array($data['status_code'], ['-1', '-2', '-3'], true)) {
                        $lockedPayment->status = SubscriptionPayment::STATUS_FAILED;
                        $lockedPayment->save();
                    }
                    return;
                }

                $lockedPayment->status = SubscriptionPayment::STATUS_PAID;
                $lockedPayment->reference = $data['payment_id'] ?? $lockedPayment->reference;
                $lockedPayment->paid_at = now();
                $lockedPayment->save();

                $subscription = $lockedPayment->subscription;
                if ($subscription !== null && $subscription->isPending()) {
                    Subscription::query()
                        ->withoutGlobalScope('business')
                        ->where('business_id', $lockedPayment->business_id)
                        ->where('id', '!=', $subscription->id)
                        ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_TRIAL])
                        ->update(['status' => Subscription::STATUS_CANCELLED, 'ends_at' => now()]);

                    $subscription->status = Subscription::STATUS_ACTIVE;
                    $subscription->starts_at = now();
                    $subscription->ends_at = $subscription->billing_cycle === 'annual'
                        ? now()->addYear()
                        : now()->addMonth();
                    $subscription->save();
                }
            });
        } catch (\Throwable $e) {
            return response('Processing error', 500);
        }

        return response('OK', 200);
    }
}
