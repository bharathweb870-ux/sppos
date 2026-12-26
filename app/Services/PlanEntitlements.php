<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;

/**
 * Subscription limits checked on the server before paid features are used.
 */
class PlanEntitlements
{
    /**
     * Prefer an active or trial subscription; otherwise the one with the latest ends_at.
     * This avoids relying on the highest id when several rows exist.
     */
    public function currentSubscription(Business $business): ?Subscription
    {
        $subscriptions = Subscription::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->with('plan')
            ->get();

        if ($subscriptions->isEmpty()) {
            return null;
        }

        $preferred = $subscriptions
            ->sortByDesc(fn (Subscription $subscription) => [
                $subscription->status === Subscription::STATUS_ACTIVE ? 1 : 0,
                $subscription->status === Subscription::STATUS_TRIAL ? 1 : 0,
                $subscription->ends_at?->timestamp ?? 0,
                $subscription->id,
            ])
            ->first();

        return $preferred;
    }

    public function features(Business $business): array
    {
        if (! $this->isEntitled($business)) {
            return [];
        }

        $subscription = $this->currentSubscription($business);

        return is_array($subscription?->plan?->features) ? $subscription->plan->features : [];
    }

    public function hasFeature(Business $business, string $feature): bool
    {
        return $this->isEntitled($business) && in_array($feature, $this->features($business), true);
    }

    /**
     * Free and Starter plans allow one business. Professional allows switching
     * between businesses. Switching is allowed when the current business or
     * any business the user belongs to has the multi_business feature.
     */
    public function canSwitchBusiness(User $user, ?Business $currentBusiness = null): bool
    {
        if ($currentBusiness !== null && $this->hasFeature($currentBusiness, 'multi_business')) {
            return true;
        }

        return $user->activeMemberships()->contains(
            fn ($membership) => $membership->business !== null
                && $this->hasFeature($membership->business, 'multi_business')
        );
    }

    public function plansWithFeature(string $feature): \Illuminate\Support\Collection
    {
        return \App\Models\SubscriptionPlan::query()
            ->where('is_active', true)
            ->whereJsonContains('features', $feature)
            ->orderBy('monthly_price')
            ->get();
    }

    public function isEntitled(Business $business): bool
    {
        $subscription = $this->currentSubscription($business);

        if ($subscription === null) {
            return false;
        }

        if ($subscription->status === Subscription::STATUS_ACTIVE) {
            return $subscription->ends_at === null || $subscription->ends_at->isFuture();
        }

        if ($subscription->status === Subscription::STATUS_TRIAL) {
            return $subscription->trial_ends_at === null || $subscription->trial_ends_at->isFuture();
        }

        return false;
    }

    public function branchLimit(Business $business): ?int
    {
        return $this->limit($business, 'max_branches');
    }

    public function employeeLimit(Business $business): ?int
    {
        return $this->limit($business, 'max_employees');
    }

    public function productLimit(Business $business): ?int
    {
        return $this->limit($business, 'max_products');
    }

    public function branchCount(Business $business): int
    {
        return Branch::query()->withoutGlobalScope('business')->where('business_id', $business->id)->count();
    }

    public function employeeCount(Business $business): int
    {
        return Employee::query()->withoutGlobalScope('business')->where('business_id', $business->id)->count();
    }

    public function productCount(Business $business): int
    {
        return Product::query()->withoutGlobalScope('business')->where('business_id', $business->id)->count();
    }

    public function canAddBranch(Business $business): bool
    {
        return $this->isEntitled($business)
            && $this->underLimit($this->branchLimit($business), $this->branchCount($business));
    }

    public function canAddEmployee(Business $business): bool
    {
        return $this->isEntitled($business)
            && $this->underLimit($this->employeeLimit($business), $this->employeeCount($business));
    }

    public function canAddProduct(Business $business): bool
    {
        return $this->isEntitled($business)
            && $this->underLimit($this->productLimit($business), $this->productCount($business));
    }

    /**
     * Returns a list of human-readable warnings when moving to a plan whose
     * limits are below the business's current usage. Data is never deleted.
     *
     * @return array<int, string>
     */
    public function downgradeWarnings(Business $business, \App\Models\SubscriptionPlan $plan): array
    {
        $warnings = [];

        if ($plan->max_branches !== null && $this->branchCount($business) > (int) $plan->max_branches) {
            $warnings[] = 'You have '.$this->branchCount($business).' branches but the new plan allows '.$plan->max_branches.'.';
        }
        if ($plan->max_employees !== null && $this->employeeCount($business) > (int) $plan->max_employees) {
            $warnings[] = 'You have '.$this->employeeCount($business).' employees but the new plan allows '.$plan->max_employees.'.';
        }
        if ($plan->max_products !== null && $this->productCount($business) > (int) $plan->max_products) {
            $warnings[] = 'You have '.$this->productCount($business).' products but the new plan allows '.$plan->max_products.'.';
        }

        return $warnings;
    }

    private function limit(Business $business, string $column): ?int
    {
        $subscription = $this->currentSubscription($business);
        $value = $subscription?->plan?->{$column};

        return $value === null ? null : (int) $value;
    }

    private function underLimit(?int $limit, int $current): bool
    {
        return $limit === null || $current < $limit;
    }
}
