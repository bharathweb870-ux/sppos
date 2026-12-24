<?php

namespace Tests\Feature\Business;

use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;

class PayHereSubscriptionTest extends PosTestCase
{
    use RefreshDatabase;

    protected function setupPayHere(string $merchantId = 'MERCHANT', string $secret = 'secret'): void
    {
        PlatformSetting::set('payment_provider', 'payhere');
        PlatformSetting::set('payment_environment', 'sandbox');
        PlatformSetting::set('payment_api_key', encrypt($merchantId));
        PlatformSetting::set('payment_secret', encrypt($secret));
    }

    private function sign(string $orderId, string $amount, string $currency, string $statusCode, string $merchantId = 'MERCHANT', string $secret = 'secret'): string
    {
        return strtoupper(md5($merchantId . $orderId . $amount . $currency . $statusCode . strtoupper(md5($secret))));
    }

    private function taxRate(): float
    {
        $settings = \App\Models\BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->first();

        if ($settings === null || ! $settings->tax_enabled) {
            return 0.0;
        }

        return (float) $settings->default_tax_rate;
    }

    /**
     * @return array{0: Subscription, 1: SubscriptionPayment, 2: string}
     */
    private function createPendingPayment(string $cycle = 'monthly'): array
    {
        $plan = SubscriptionPlan::query()->where('slug', '!=', 'trial')->where('monthly_price', '>', 0)->firstOrFail();

        $this->actingAs($this->owner)->post('/subscription/select', [
            'plan_id' => $plan->id,
            'billing_cycle' => $cycle,
        ])->assertRedirect(route('subscription.checkout'));

        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('status', Subscription::STATUS_PENDING)
            ->firstOrFail();

        $payment = SubscriptionPayment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('subscription_id', $subscription->id)
            ->firstOrFail();

        $taxRate = $this->taxRate();
        $total = (float) $payment->amount + ((float) $payment->amount) * ($taxRate / 100);
        $totalStr = number_format($total, 2, '.', '');

        return [$subscription, $payment, $totalStr];
    }

    public function test_environment_distinguishes_sandbox(): void
    {
        $this->setupPayHere();
        $service = app(\App\Services\PlatformPaymentService::class);
        $this->assertSame('sandbox', $service->environment());
        $this->assertSame('https://sandbox.payhere.lk/pay/checkout', $service->checkoutUrl());
        $this->assertTrue($service->isConfigured());
    }

    public function test_invalid_signature_rejected(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => 'invalid',
        ])->assertStatus(400);

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $payment->status);
    }

    public function test_invalid_merchant_rejected(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'WRONG',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(400);

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $payment->status);
    }

    public function test_unknown_order_rejected(): void
    {
        $this->setupPayHere();

        $sig = $this->sign('PAY-99999-00000', '10.00', 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => 'PAY-99999-00000',
            'payhere_amount' => '10.00',
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(404);
    }

    public function test_amount_mismatch_rejected(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, '999.00', 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => '999.00',
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(400);

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $payment->status);
    }

    public function test_currency_mismatch_rejected(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'LKR', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'LKR',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(400);

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, $payment->status);
    }

    public function test_failed_payment_marks_payment_failed(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '-2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '-2',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $payment->refresh();
        $subscription->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_FAILED, $payment->status);
        $this->assertSame(Subscription::STATUS_PENDING, $subscription->status);
    }

    public function test_cancelled_payment_marks_payment_failed(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '-1');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '-1',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_FAILED, $payment->status);
    }

    public function test_successful_payment_activates_subscription(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment('monthly');

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payment_id' => 'PH-123',
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $payment->refresh();
        $subscription->refresh();

        $this->assertSame(SubscriptionPayment::STATUS_PAID, $payment->status);
        $this->assertSame('PH-123', $payment->reference);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
        $this->assertNotNull($subscription->starts_at);
        $this->assertNotNull($subscription->ends_at);
        $this->assertTrue($subscription->ends_at->greaterThan(now()));
    }

    public function test_monthly_plan_ends_in_one_month(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment('monthly');

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $subscription->refresh();
        $this->assertLessThanOrEqual(32, now()->diffInDays($subscription->ends_at, false));
        $this->assertGreaterThanOrEqual(27, now()->diffInDays($subscription->ends_at, false));
    }

    public function test_yearly_plan_ends_in_one_year(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment('annual');

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $subscription->refresh();
        $this->assertGreaterThanOrEqual(360, now()->diffInDays($subscription->ends_at, false));
    }

    public function test_duplicate_notification_is_idempotent(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $payload = [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payment_id' => 'PH-123',
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ];

        $this->post(route('payments.payhere.notify'), $payload)->assertStatus(200);
        $this->post(route('payments.payhere.notify'), $payload)->assertStatus(200);

        $this->assertSame(1, SubscriptionPayment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('status', SubscriptionPayment::STATUS_PAID)->count());

        $subscription->refresh();
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
    }

    public function test_repeated_notification_after_success_does_not_change_ends_at(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $payload = [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payment_id' => 'PH-123',
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ];

        $this->post(route('payments.payhere.notify'), $payload)->assertStatus(200);
        $subscription->refresh();
        $endsAt = $subscription->ends_at->toDateTimeString();

        $this->post(route('payments.payhere.notify'), $payload)->assertStatus(200);
        $subscription->refresh();
        $this->assertSame($endsAt, $subscription->ends_at->toDateTimeString());
    }

    public function test_trial_to_paid_cancels_old_trial(): void
    {
        $this->setupPayHere();
        $trialSub = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame(Subscription::STATUS_TRIAL, $trialSub->status);

        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $subscription->refresh();
        $trialSub->refresh();
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
        $this->assertSame(Subscription::STATUS_CANCELLED, $trialSub->status);
    }

    public function test_browser_callback_does_not_activate_without_paid(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $this->actingAs($this->owner)->get('/subscription/callback')
            ->assertRedirect(route('subscription.checkout'));

        $subscription->refresh();
        $this->assertSame(Subscription::STATUS_PENDING, $subscription->status);
    }

    public function test_browser_callback_does_not_change_after_paid(): void
    {
        $this->setupPayHere();
        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $subscription->refresh();
        $endsAt = $subscription->ends_at->toDateTimeString();

        $this->actingAs($this->owner)->get('/subscription/callback')->assertRedirect();
        $subscription->refresh();
        $this->assertSame($endsAt, $subscription->ends_at->toDateTimeString());
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
    }

    public function test_tax_inclusive_amount_matches(): void
    {
        $this->setupPayHere();
        \App\Models\BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->update(['tax_enabled' => true, 'default_tax_rate' => 10]);

        [$subscription, $payment, $total] = $this->createPendingPayment();

        $sig = $this->sign($payment->invoice_number, $total, 'USD', '2');

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => $payment->invoice_number,
            'payhere_amount' => $total,
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => $sig,
        ])->assertStatus(200);

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_PAID, $payment->status);
    }

    public function test_pending_payment_is_reused_not_duplicated(): void
    {
        $this->setupPayHere();
        $plan = SubscriptionPlan::query()->where('slug', '!=', 'trial')->where('monthly_price', '>', 0)->firstOrFail();

        $this->actingAs($this->owner)->post('/subscription/select', [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertRedirect(route('subscription.checkout'));

        $countBefore = SubscriptionPayment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count();

        $this->actingAs($this->owner)->post('/subscription/select', [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertRedirect(route('subscription.checkout'));

        $countAfter = SubscriptionPayment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count();

        $this->assertSame($countBefore, $countAfter);
    }

    public function test_expired_subscription_is_not_entitled(): void
    {
        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $subscription->status = Subscription::STATUS_ACTIVE;
        $subscription->ends_at = now()->subDay();
        $subscription->save();

        $this->assertFalse(app(\App\Services\PlanEntitlements::class)->isEntitled($this->business));
    }

    public function test_unique_order_id_generated(): void
    {
        $this->setupPayHere();
        [$s1, $p1, $t1] = $this->createPendingPayment();
        $this->assertMatchesRegularExpression('/^PAY-\d{4}-\d{5}$/', $p1->invoice_number);
    }
}
