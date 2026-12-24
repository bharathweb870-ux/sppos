<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessType;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function index(Request $request): View
    {
        $query = Business::query()
            ->with(['type', 'latestSubscription.plan'])
            ->withCount(['branches', 'memberships']);

        if (($search = trim((string) $request->query('search', ''))) !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('slug', 'like', '%'.$search.'%');
            });
        }

        if (($typeId = $request->integer('type')) > 0) {
            $query->where('business_type_id', $typeId);
        }

        $status = (string) $request->query('status', '');
        if (in_array($status, ['active', 'suspended'], true)) {
            $query->where('status', $status);
        }

        if (($planId = $request->integer('plan')) > 0) {
            $query->whereHas('latestSubscription', fn ($inner) => $inner
                ->withoutGlobalScope('business')
                ->where('subscription_plan_id', $planId));
        }

        $from = $this->validDate($request->query('from'));
        if ($from !== null) {
            $query->whereDate('created_at', '>=', $from);
        }

        $to = $this->validDate($request->query('to'));
        if ($to !== null) {
            $query->whereDate('created_at', '<=', $to);
        }

        return view('admin.businesses.index', [
            'businesses' => $query->latest('id')->paginate(15)->withQueryString(),
            'types' => BusinessType::query()->orderBy('name')->get(),
            'plans' => SubscriptionPlan::query()->orderBy('name')->get(),
            'filters' => $request->only(['search', 'type', 'status', 'plan', 'from', 'to']),
        ]);
    }

    public function show(Request $request, Business $business): View
    {
        $admin = $request->user('platform_admin');

        $business->load(['type', 'owner', 'latestSubscription.plan']);

        $subscriptions = $business->subscriptions()
            ->withoutGlobalScope('business')
            ->with('plan')
            ->latest('id')
            ->get();

        $payments = \App\Models\SubscriptionPayment::query()
            ->where('business_id', $business->id)
            ->with('plan')
            ->latest('id')
            ->limit(20)
            ->get();

        return view('admin.businesses.show', [
            'admin' => $admin,
            'business' => $business,
            'subscriptions' => $subscriptions,
            'payments' => $payments,
            'counts' => [
                'branches' => $business->branches()->withoutGlobalScope('business')->count(),
                'memberships' => $business->memberships()->count(),
                'products' => \App\Models\Product::query()->withoutGlobalScope('business')->where('business_id', $business->id)->count(),
                'categories' => \App\Models\Category::query()->withoutGlobalScope('business')->where('business_id', $business->id)->count(),
                'employees' => \App\Models\Employee::query()->withoutGlobalScope('business')->where('business_id', $business->id)->count(),
            ],
        ]);
    }

    public function suspend(Request $request, Business $business): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $business->status = 'suspended';
        $business->suspended_at = now();
        $business->suspension_reason = $data['reason'] ?? null;
        $business->save();

        return back()->with('status', 'Business "'.$business->name.'" is suspended.');
    }

    public function activate(Business $business): RedirectResponse
    {
        $business->status = 'active';
        $business->suspended_at = null;
        $business->suspension_reason = null;
        $business->save();

        return back()->with('status', 'Business "'.$business->name.'" is active.');
    }

    public function updateNotes(Request $request, Business $business): RedirectResponse
    {
        $data = $request->validate([
            'internal_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $business->internal_notes = $data['internal_notes'] ?? null;
        $business->save();

        return back()->with('status', 'Internal notes saved.');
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
