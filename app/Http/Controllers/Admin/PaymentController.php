<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $query = SubscriptionPayment::query()->with(['business', 'plan']);

        $status = (string) $request->query('status', '');
        if (array_key_exists($status, SubscriptionPayment::STATUSES)) {
            $query->where('status', $status);
        }

        if (($search = trim((string) $request->query('search', ''))) !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('invoice_number', 'like', '%'.$search.'%')
                    ->orWhere('reference', 'like', '%'.$search.'%')
                    ->orWhereHas('business', function ($businessQuery) use ($search) {
                        $businessQuery->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
            });
        }

        if (($from = $this->validDate($request->query('from'))) !== null) {
            $query->whereDate('paid_at', '>=', $from);
        }

        if (($to = $this->validDate($request->query('to'))) !== null) {
            $query->whereDate('paid_at', '<=', $to);
        }

        return view('admin.payments.index', [
            'payments' => $query->latest('id')->paginate(15)->withQueryString(),
            'statuses' => SubscriptionPayment::STATUSES,
            'filters' => $request->only(['status', 'search', 'from', 'to']),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.payments.create', [
            'businesses' => Business::query()->orderBy('name')->get(['id', 'name', 'currency']),
            'plans' => SubscriptionPlan::query()->orderBy('name')->get(['id', 'name']),
            'subscriptions' => Subscription::query()
                ->withoutGlobalScope('business')
                ->with(['business:id,name', 'plan:id,name'])
                ->latest('id')
                ->get(),
            'methods' => SubscriptionPayment::METHODS,
            'preselectedBusiness' => $request->integer('business_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_id' => ['required', 'integer', 'exists:businesses,id'],
            'subscription_id' => ['nullable', 'integer', 'exists:subscriptions,id'],
            'plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'status' => ['required', Rule::in([SubscriptionPayment::STATUS_PENDING, SubscriptionPayment::STATUS_PAID])],
            'method' => ['nullable', Rule::in(array_keys(SubscriptionPayment::METHODS))],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $subscription = null;
        if (! empty($data['subscription_id'])) {
            $subscription = Subscription::query()->withoutGlobalScope('business')->findOrFail($data['subscription_id']);
            if ($subscription->business_id !== (int) $data['business_id']) {
                throw ValidationException::withMessages([
                    'subscription_id' => 'The selected subscription does not belong to this business.',
                ]);
            }
        }

        $planId = $data['plan_id'] ?? null;
        if ($planId === null && $subscription !== null) {
            $planId = $subscription->subscription_plan_id;
        }

        $payment = new SubscriptionPayment([
            'subscription_id' => $subscription?->id,
            'plan_id' => $planId,
            'invoice_number' => $this->nextInvoiceNumber(),
            'amount' => $data['amount'],
            'currency' => strtoupper($data['currency']),
            'status' => $data['status'],
            'method' => $data['method'] ?? null,
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'period_start' => $data['period_start'] ?? null,
            'period_end' => $data['period_end'] ?? null,
            'paid_at' => $data['status'] === SubscriptionPayment::STATUS_PAID
                ? ($data['paid_at'] ?? now())
                : null,
        ]);
        $payment->business_id = (int) $data['business_id'];
        $payment->recorded_by = $request->user('platform_admin')->id;
        $payment->save();

        return redirect()->route('admin.payments.index')
            ->with('status', 'Payment '.$payment->invoice_number.' recorded.');
    }

    public function updateStatus(Request $request, SubscriptionPayment $payment): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([
                SubscriptionPayment::STATUS_PAID,
                SubscriptionPayment::STATUS_FAILED,
                SubscriptionPayment::STATUS_REFUNDED,
            ])],
        ]);

        $allowed = [
            SubscriptionPayment::STATUS_PENDING => [SubscriptionPayment::STATUS_PAID, SubscriptionPayment::STATUS_FAILED],
            SubscriptionPayment::STATUS_PAID => [SubscriptionPayment::STATUS_REFUNDED],
            SubscriptionPayment::STATUS_FAILED => [],
            SubscriptionPayment::STATUS_REFUNDED => [],
        ];

        if (! in_array($data['status'], $allowed[$payment->status] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => 'Cannot change a '.$payment->status.' payment to '.$data['status'].'.',
            ]);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($payment, $data) {
            $payment = SubscriptionPayment::query()
                ->withoutGlobalScope('business')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $allowed = [
                SubscriptionPayment::STATUS_PENDING => [SubscriptionPayment::STATUS_PAID, SubscriptionPayment::STATUS_FAILED],
                SubscriptionPayment::STATUS_PAID => [SubscriptionPayment::STATUS_REFUNDED],
                SubscriptionPayment::STATUS_FAILED => [],
                SubscriptionPayment::STATUS_REFUNDED => [],
            ];

            if (! in_array($data['status'], $allowed[$payment->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot change a '.$payment->status.' payment to '.$data['status'].'.',
                ]);
            }

            $payment->status = $data['status'];
            if ($data['status'] === SubscriptionPayment::STATUS_PAID) {
                $payment->paid_at = now();
            }
            if ($data['status'] === SubscriptionPayment::STATUS_REFUNDED) {
                $payment->refunded_at = now();
            }
            $payment->save();

            if ($payment->subscription_id !== null) {
                $subscription = Subscription::query()
                    ->withoutGlobalScope('business')
                    ->whereKey($payment->subscription_id)
                    ->lockForUpdate()
                    ->first();

                if ($subscription !== null) {
                    if ($data['status'] === SubscriptionPayment::STATUS_PAID && $subscription->isPending()) {
                        Subscription::query()
                            ->withoutGlobalScope('business')
                            ->where('business_id', $subscription->business_id)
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

                    if ($data['status'] === SubscriptionPayment::STATUS_REFUNDED) {
                        $subscription->status = Subscription::STATUS_CANCELLED;
                        $subscription->ends_at = now();
                        $subscription->save();
                    }
                }
            }

            return back()->with('status', 'Payment '.$payment->invoice_number.' is now '.$payment->status.'.');
        });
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

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $parsed = \DateTime::createFromFormat('Y-m-d', $value);

        return ($parsed !== false && $parsed->format('Y-m-d') === $value) ? $value : null;
    }
}
