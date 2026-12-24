<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Free Trial',
                'slug' => 'trial',
                'description' => '14-day trial with core features.',
                'monthly_price' => 0,
                'annual_price' => 0,
                'trial_days' => 14,
                'max_branches' => 2,
                'max_employees' => 3,
                'max_products' => 100,
                'features' => ['core', 'pos'],
                'is_active' => true,
            ],
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'For single-location shops.',
                'monthly_price' => 19,
                'annual_price' => 190,
                'trial_days' => 14,
                'max_branches' => 2,
                'max_employees' => 10,
                'max_products' => 2000,
                'features' => ['core', 'pos', 'inventory', 'purchases', 'reports'],
                'is_active' => true,
            ],
            [
                'name' => 'Professional',
                'slug' => 'professional',
                'description' => 'For growing multi-branch businesses.',
                'monthly_price' => 49,
                'annual_price' => 490,
                'trial_days' => 14,
                'max_branches' => 10,
                'max_employees' => 100,
                'max_products' => 50000,
                'features' => ['core', 'pos', 'inventory', 'purchases', 'reports', 'finance', 'industry_modules'],
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
