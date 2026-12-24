<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $query = Subscription::query()
            ->withoutGlobalScope('business')
            ->with(['business', 'plan']);

        $status = (string) $request->query('status', '');
        if (in_array($status, $this->statuses(), true)) {
            $query->where('status', $status);
        }

        if (($planId = $request->integer('plan')) > 0) {
            $query->where('subscription_plan_id', $planId);
        }

        if (($search = trim((string) $request->query('search', ''))) !== '') {
            $query->whereHas('business', function ($inner) use ($search) {
                $inner->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        return view('admin.subscriptions.index', [
            'subscriptions' => $query->latest('id')->paginate(15)->withQueryString(),
            'plans' => SubscriptionPlan::query()->orderBy('name')->get(),
            'statuses' => self::statusList(),
            'filters' => $request->only(['status', 'plan', 'search']),
        ]);
    }

    public function edit(Subscription $subscription): View
    {
        $subscription->load(['business', 'plan']);

        return view('admin.subscriptions.edit', [
            'subscription' => $subscription,
            'plans' => SubscriptionPlan::query()->orderBy('name')->get(),
            'statuses' => self::statusList(),
            'cycles' => ['monthly' => 'Monthly', 'annual' => 'Annual'],
        ]);
    }

    public function update(Request $request, Subscription $subscription): RedirectResponse
    {
        $data = $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'status' => ['required', Rule::in($this->statuses())],
            'billing_cycle' => ['required', Rule::in(['monthly', 'annual'])],
            'starts_at' => ['nullable', 'date'],
            'trial_ends_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        $subscription->fill([
            'subscription_plan_id' => $data['subscription_plan_id'],
            'status' => $data['status'],
            'billing_cycle' => $data['billing_cycle'],
            'trial_ends_at' => $data['trial_ends_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
        ]);

        if (! empty($data['starts_at'])) {
            $subscription->starts_at = $data['starts_at'];
        } elseif ($subscription->starts_at === null) {
            $subscription->starts_at = now();
        }

        $subscription->save();

        return redirect()->route('admin.subscriptions.index')
            ->with('status', 'Subscription updated for '.($subscription->business?->name ?? 'business').'.');
    }

    /**
     * @return array<int, string>
     */
    private function statuses(): array
    {
        return array_keys(self::statusList());
    }

    /**
     * @return array<string, string>
     */
    public static function statusList(): array
    {
        return [
            Subscription::STATUS_PENDING => 'Pending',
            Subscription::STATUS_TRIAL => 'Trial',
            Subscription::STATUS_ACTIVE => 'Active',
            Subscription::STATUS_PAST_DUE => 'Past due',
            Subscription::STATUS_SUSPENDED => 'Suspended',
            Subscription::STATUS_CANCELLED => 'Cancelled',
            Subscription::STATUS_EXPIRED => 'Expired',
        ];
    }
}
