<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Services\PlanEntitlements;
use App\Services\PlatformPaymentService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly PlanEntitlements $entitlements,
    ) {
    }

    public function index(Request $request, TenantContext $context): View|RedirectResponse
    {
        $this->authorizeOwner($context);

        $business = $context->business();
        $subscription = $this->entitlements->currentSubscription($business);

        if ($subscription !== null && $subscription->isPending()) {
            return redirect()->route('subscription.checkout');
        }

        if ($subscription !== null && $this->entitlements->isEntitled($business)) {
            return redirect()->route('dashboard');
        }

        return view('subscriptions.index', [
            'business' => $business,
            'currency' => 'USD',
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('monthly_price')->get(),
            'subscription' => $subscription,
            'payment' => $this->latestPayment($business),
        ]);
    }

    public function select(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeOwner($context);

        $business = $context->business();
        $subscription = $this->entitlements->currentSubscription($business);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'annual'])],
        ]);

        $plan = SubscriptionPlan::query()->where('is_active', true)->findOrFail($data['plan_id']);

        $warnings = $this->entitlements->downgradeWarnings($business, $plan);
        if ($warnings !== []) {
            session()->flash('subscription_warnings', $warnings);
        }

        // Allow an entitled business to change to a different plan or billing cycle.
        if ($subscription !== null && $this->entitlements->isEntitled($business)
            && (int) $subscription->subscription_plan_id === (int) $plan->id
            && $subscription->billing_cycle === $data['billing_cycle']) {
            return redirect()->route('dashboard');
        }

        $amount = $data['billing_cycle'] === 'annual'
            ? (float) $plan->annual_price
            : (float) $plan->monthly_price;

        return DB::transaction(function () use ($business, $plan, $data, $amount, $subscription) {
            if ($subscription !== null && $subscription->isPending()) {
                $subscription->fill([
                    'subscription_plan_id' => $plan->id,
                    'billing_cycle' => $data['billing_cycle'],
                ]);
                $subscription->save();
            } else {
                $subscription = new Subscription([
                    'subscription_plan_id' => $plan->id,
                    'status' => Subscription::STATUS_PENDING,
                    'billing_cycle' => $data['billing_cycle'],
                    'starts_at' => null,
                    'trial_ends_at' => null,
                    'ends_at' => null,
                ]);
                $subscription->business_id = $business->id;
                $subscription->save();
            }

            if ($amount <= 0) {
                Subscription::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $business->id)
                    ->where('id', '!=', $subscription->id)
                    ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_TRIAL])
                    ->update(['status' => Subscription::STATUS_CANCELLED, 'ends_at' => now()]);

                $subscription->status = $plan->trial_days > 0
                    ? Subscription::STATUS_TRIAL
                    : Subscription::STATUS_ACTIVE;
                $subscription->starts_at = now();
                if ($subscription->status === Subscription::STATUS_TRIAL) {
                    $subscription->trial_ends_at = now()->addDays((int) $plan->trial_days);
                } else {
                    $subscription->ends_at = $data['billing_cycle'] === 'annual'
                        ? now()->addYear()
                        : now()->addMonth();
                }
                $subscription->save();

                $settings = BusinessSetting::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->id)
                    ->first();

                if ($settings !== null && $settings->onboarding_completed_at !== null) {
                    return redirect()->route('dashboard')->with('status', 'Your '.$plan->name.' plan is active.');
                }

                return redirect()->route('onboarding')->with('status', 'Your '.$plan->name.' plan is active.');
            }

            $payment = $this->pendingPayment($business, $subscription, $plan, $amount, $data['billing_cycle']);
            $payment->save();

            return redirect()->route('subscription.checkout');
        });
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        return $this->select($request, $context);
    }

    public function checkout(Request $request, TenantContext $context): View|RedirectResponse
    {
        $this->authorizeOwner($context);

        $business = $context->business();
        $subscription = $this->entitlements->currentSubscription($business);

        if ($subscription === null || ! $subscription->isPending()) {
            if ($subscription !== null && $this->entitlements->isEntitled($business)) {
                return redirect()->route('dashboard');
            }

            return redirect()->route('subscription.index');
        }

        $payment = $this->latestPayment($business);

        $total = $this->totalAmount($payment, $business);

        return view('subscriptions.checkout', [
            'business' => $business,
            'currency' => 'USD',
            'subscription' => $subscription,
            'plan' => $subscription->plan,
            'payment' => $payment,
            'taxRate' => $this->taxRate($business),
            'total' => $total,
            'payhere' => $this->payhereCheckout($business, $payment, $total),
        ]);
    }

    public function callback(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeOwner($context);

        $business = $context->business();
        $subscription = $this->entitlements->currentSubscription($business);
        $payment = $this->latestPayment($business);

        if ($payment !== null && $payment->status === SubscriptionPayment::STATUS_PAID) {
            if ($subscription !== null && $subscription->isPending()) {
                Subscription::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $business->id)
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

            $settings = BusinessSetting::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->first();

            if ($settings !== null && $settings->onboarding_completed_at !== null) {
                return redirect()->route('dashboard')->with('status', 'Payment confirmed. Your subscription is active.');
            }

            return redirect()->route('onboarding')->with('status', 'Payment confirmed. Your subscription is active.');
        }

        return redirect()->route('subscription.checkout')
            ->with('status', 'Payment is still pending confirmation.');
    }

    public function upgrade(Request $request, TenantContext $context): View
    {
        $business = $context->business();
        $feature = (string) $request->query('feature', '');

        $plans = $feature !== ''
            ? $this->entitlements->plansWithFeature($feature)
            : SubscriptionPlan::query()->where('is_active', true)->orderBy('monthly_price')->get();

        if ($plans->isEmpty()) {
            $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('monthly_price')->get();
        }

        return view('subscriptions.upgrade', [
            'business' => $business,
            'feature' => $feature,
            'plans' => $plans,
            'isOwner' => $context->isOwner(),
        ]);
    }

    public function status(Request $request, TenantContext $context): View
    {
        $this->authorizeOwner($context);

        $business = $context->business();

        return view('subscriptions.status', [
            'business' => $business,
            'subscription' => $this->entitlements->currentSubscription($business),
            'payment' => $this->latestPayment($business),
        ]);
    }

    private function payhereCheckout(Business $business, ?SubscriptionPayment $payment, float $total): ?array
    {
        $service = app(PlatformPaymentService::class);

        if (! $service->isConfigured() || $service->provider() !== 'payhere' || $payment === null) {
            return null;
        }

        $amount = number_format($total, 2, '.', '');
        $currency = 'USD';
        $hash = $service->checkoutHash((string) $payment->invoice_number, $amount, $currency);

        if ($hash === null) {
            return null;
        }

        $owner = $business->owner;
        $name = (string) ($owner?->name ?: $business->name);
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [
            'url' => $service->checkoutUrl(),
            'merchant_id' => (string) $service->apiKey(),
            'return_url' => route('subscription.callback'),
            'cancel_url' => route('subscription.checkout'),
            'notify_url' => (string) (config('services.payhere.notify_url') ?: route('payments.payhere.notify')),
            'order_id' => (string) $payment->invoice_number,
            'items' => ($payment->plan?->name ?? 'Subscription') . ' subscription',
            'currency' => $currency,
            'amount' => $amount,
            'first_name' => (string) ($parts[0] ?? $business->name),
            'last_name' => (string) ($parts[1] ?? ''),
            'email' => (string) ($owner?->email ?: $business->email),
            'phone' => (string) ($business->mobile ?? ''),
            'address' => (string) ($business->address ?? ''),
            'city' => (string) ($business->country ?? ''),
            'country' => (string) ($business->country ?? ''),
            'hash' => $hash,
        ];
    }

    private function authorizeOwner(TenantContext $context): void
    {
        abort_unless($context->isSet() && $context->isOwner(), 403);
    }

    private function latestPayment(Business $business): ?SubscriptionPayment
    {
        return SubscriptionPayment::query()
            ->where('business_id', $business->id)
            ->latest('id')
            ->first();
    }

    private function pendingPayment(
        Business $business,
        Subscription $subscription,
        SubscriptionPlan $plan,
        float $amount,
        string $cycle
    ): SubscriptionPayment {
        $payment = SubscriptionPayment::query()
            ->where('business_id', $business->id)
            ->where('status', SubscriptionPayment::STATUS_PENDING)
            ->latest('id')
            ->first();

        if ($payment === null) {
            $payment = new SubscriptionPayment();
        }

        $payment->business_id = $business->id;
        $payment->subscription_id = $subscription->id;
        $payment->plan_id = $plan->id;
        $payment->invoice_number = $payment->invoice_number ?: $this->nextInvoiceNumber();
        $payment->amount = $amount;
        $payment->currency = 'USD';
        $payment->status = SubscriptionPayment::STATUS_PENDING;
        $payment->method = null;
        $payment->period_start = now()->toDateString();
        $payment->period_end = $cycle === 'annual'
            ? now()->addYear()->toDateString()
            : now()->addMonth()->toDateString();
        $payment->paid_at = null;

        return $payment;
    }

    private function taxRate(Business $business): float
    {
        $settings = BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->first();

        if ($settings === null || ! $settings->tax_enabled) {
            return 0.0;
        }

        return (float) $settings->default_tax_rate;
    }

    private function totalAmount(?SubscriptionPayment $payment, Business $business): float
    {
        if ($payment === null) {
            return 0.0;
        }

        $tax = bcdiv(bcmul((string) $payment->amount, (string) $this->taxRate($business), 6), '100', 6);

        return (float) bcadd((string) $payment->amount, $tax, 6);
    }

    private function nextInvoiceNumber(): string
    {
        $year = now()->format('Y');
        $number = SubscriptionPayment::query()->where('invoice_number', 'like', 'PAY-'.$year.'-%')->count() + 1;

        do {
            $invoice = 'PAY-'.$year.'-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
            $exists = SubscriptionPayment::query()->where('invoice_number', $invoice)->exists();
            $number++;
        } while ($exists);

        return $invoice;
    }
}
