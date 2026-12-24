<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * LOCAL DEVELOPMENT ONLY. Gives the demo business an active paid plan and
 * one paid payment so the platform dashboard has real data to show.
 */
class DemoPlatformDataSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::query()->where('slug', 'demo-mart')->first();

        if ($business === null) {
            return;
        }

        $starter = SubscriptionPlan::query()->where('slug', 'starter')->first();

        if ($starter === null) {
            return;
        }

        $subscription = Subscription::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->latest('id')
            ->first();

        if ($subscription === null) {
            return;
        }

        $subscription->subscription_plan_id = $starter->id;
        $subscription->status = Subscription::STATUS_ACTIVE;
        $subscription->billing_cycle = 'monthly';
        $subscription->trial_ends_at = null;
        $subscription->starts_at = now()->subDays(5);
        $subscription->ends_at = now()->addDays(25);
        $subscription->save();

        SubscriptionPayment::query()->firstOrCreate(
            ['invoice_number' => 'PAY-'.now()->format('Y').'-00001'],
            [
                'business_id' => $business->id,
                'subscription_id' => $subscription->id,
                'plan_id' => $starter->id,
                'amount' => $starter->monthly_price,
                'currency' => $business->currency,
                'status' => SubscriptionPayment::STATUS_PAID,
                'method' => 'bank_transfer',
                'paid_at' => now()->subDays(5),
                'period_start' => now()->subDays(5)->toDateString(),
                'period_end' => now()->addDays(25)->toDateString(),
                'notes' => 'Local demo payment.',
            ]
        );
    }
}
