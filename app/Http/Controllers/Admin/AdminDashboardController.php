<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $admin = $request->user('platform_admin');

        $subscriptions = Subscription::query()
            ->withoutGlobalScope('business')
            ->with('plan')
            ->get();

        $activeSubscriptions = $subscriptions->where('status', Subscription::STATUS_ACTIVE);
        $trialCount = $subscriptions->filter(fn (Subscription $sub) => $sub->isOnTrial())->count();
        $expiredCount = $subscriptions->filter(function (Subscription $sub) {
            return $sub->status === Subscription::STATUS_EXPIRED
                || ($sub->status === Subscription::STATUS_TRIAL && $sub->trial_ends_at !== null && $sub->trial_ends_at->isPast());
        })->count();

        $mrr = 0.0;
        foreach ($activeSubscriptions as $subscription) {
            if ($subscription->plan === null) {
                continue;
            }
            $mrr += $subscription->billing_cycle === 'annual'
                ? ((float) $subscription->plan->annual_price / 12)
                : (float) $subscription->plan->monthly_price;
        }
        $mrr = round($mrr, 2);

        $paidPayments = SubscriptionPayment::query()->where('status', SubscriptionPayment::STATUS_PAID);
        $subscriptionRevenue = round((float) (clone $paidPayments)->sum('amount'), 2);

        $pendingQuery = SubscriptionPayment::query()->where('status', SubscriptionPayment::STATUS_PENDING);
        $pendingCount = (clone $pendingQuery)->count();
        $pendingAmount = round((float) (clone $pendingQuery)->sum('amount'), 2);

        // Last 6 months of business registrations and paid revenue.
        $months = collect(range(5, 0))->map(fn (int $i) => now()->subMonths($i)->startOfMonth());
        $monthKeys = $months->map(fn (Carbon $month) => $month->format('Y-m'));

        $registrationsByMonth = Business::query()
            ->where('created_at', '>=', $months->first())
            ->get(['created_at'])
            ->groupBy(fn (Business $business) => $business->created_at->format('Y-m'))
            ->map->count();

        $revenueByMonth = SubscriptionPayment::query()
            ->where('status', SubscriptionPayment::STATUS_PAID)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $months->first())
            ->get(['amount', 'paid_at'])
            ->groupBy(fn (SubscriptionPayment $payment) => $payment->paid_at->format('Y-m'))
            ->map(fn ($group) => round((float) $group->sum('amount'), 2));

        $distribution = $subscriptions
            ->groupBy(fn (Subscription $sub) => $sub->plan?->name ?? 'No plan')
            ->map->count();

        return view('admin.dashboard', [
            'admin' => $admin,
            'canViewFinancials' => $admin->canViewFinancials(),
            'stats' => [
                'total_businesses' => Business::query()->count(),
                'active_businesses' => Business::query()->where('status', 'active')->count(),
                'suspended_businesses' => Business::query()->where('status', 'suspended')->count(),
                'trial_businesses' => $trialCount,
                'total_users' => User::query()->count(),
                'total_branches' => Branch::query()->withoutGlobalScope('business')->count(),
                'mrr' => $mrr,
                'subscription_revenue' => $subscriptionRevenue,
                'pending_payments_count' => $pendingCount,
                'pending_payments_amount' => $pendingAmount,
                'expired_subscriptions' => $expiredCount,
                'new_registrations' => Business::query()->where('created_at', '>=', now()->startOfMonth())->count(),
            ],
            'growthChart' => [
                'labels' => $months->map(fn (Carbon $month) => $month->format('M Y'))->values()->all(),
                'data' => $monthKeys->map(fn (string $key) => (int) ($registrationsByMonth[$key] ?? 0))->values()->all(),
            ],
            'revenueChart' => [
                'labels' => $months->map(fn (Carbon $month) => $month->format('M Y'))->values()->all(),
                'data' => $monthKeys->map(fn (string $key) => (float) ($revenueByMonth[$key] ?? 0))->values()->all(),
            ],
            'distributionChart' => [
                'labels' => $distribution->keys()->values()->all(),
                'data' => $distribution->values()->values()->all(),
            ],
        ]);
    }
}
