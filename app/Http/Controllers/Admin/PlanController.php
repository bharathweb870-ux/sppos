<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => SubscriptionPlan::query()->withCount('subscriptions')->orderBy('monthly_price')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => new SubscriptionPlan(['is_active' => true, 'trial_days' => 14])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $plan = new SubscriptionPlan();
        $this->fillPlan($plan, $data, $request);
        $plan->save();

        return redirect()->route('admin.plans.index')->with('status', 'Plan "'.$plan->name.'" created.');
    }

    public function edit(SubscriptionPlan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan]);
    }

    public function update(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan);

        $this->fillPlan($plan, $data, $request);
        $plan->save();

        return redirect()->route('admin.plans.index')->with('status', 'Plan "'.$plan->name.'" updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SubscriptionPlan $plan = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'required', 'string', 'max:100', 'alpha_dash',
                Rule::unique('subscription_plans', 'slug')->ignore($plan?->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'annual_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_employees' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_products' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'features' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillPlan(SubscriptionPlan $plan, array $data, Request $request): void
    {
        $features = collect(explode(',', (string) ($data['features'] ?? '')))
            ->map(fn (string $feature) => trim($feature))
            ->filter()
            ->unique()
            ->reject(fn (string $feature) => $feature === 'industry_modules')
            ->values()
            ->all();

        $plan->fill([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'monthly_price' => $data['monthly_price'],
            'annual_price' => $data['annual_price'],
            'trial_days' => $data['trial_days'],
            'max_branches' => $data['max_branches'] ?? null,
            'max_employees' => $data['max_employees'] ?? null,
            'max_products' => $data['max_products'] ?? null,
            'features' => $features === [] ? null : $features,
        ]);
        $plan->is_active = $request->boolean('is_active');
    }
}
