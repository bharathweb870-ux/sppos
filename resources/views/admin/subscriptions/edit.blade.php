@extends('layouts.admin')

@section('title', 'Manage subscription - Platform Admin')
@section('heading', 'Manage subscription')

@section('content')
    <div class="mb-6">
        <a href="{{ route('admin.subscriptions.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All subscriptions</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $subscription->business?->name ?? 'Business' }}</h1>
        <p class="mt-1 text-sm text-slate-500">Current plan: {{ $subscription->plan?->name ?? '—' }} &middot; {{ ucfirst(str_replace('_', ' ', $subscription->status)) }}</p>
    </div>

    <form method="POST" action="{{ route('admin.subscriptions.update', $subscription) }}"
          class="grid max-w-3xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @method('PUT')

        <div>
            <label class="block text-sm font-medium text-slate-700">Plan</label>
            <select name="subscription_plan_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}" @selected((int) old('subscription_plan_id', $subscription->subscription_plan_id) === $plan->id)>
                        {{ $plan->name }} ({{ number_format((float) $plan->monthly_price, 2) }}/month)
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Status</label>
            <select name="status" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(old('status', $subscription->status) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Billing cycle</label>
            <select name="billing_cycle" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach ($cycles as $value => $label)
                    <option value="{{ $value }}" @selected(old('billing_cycle', $subscription->billing_cycle) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Starts at</label>
            <input name="starts_at" type="date" value="{{ old('starts_at', $subscription->starts_at?->format('Y-m-d')) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Trial ends at</label>
            <input name="trial_ends_at" type="date" value="{{ old('trial_ends_at', $subscription->trial_ends_at?->format('Y-m-d')) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Ends at</label>
            <input name="ends_at" type="date" value="{{ old('ends_at', $subscription->ends_at?->format('Y-m-d')) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save subscription</button>
            <a href="{{ route('admin.payments.create', ['business_id' => $subscription->business_id]) }}"
               class="ml-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Record a payment</a>
        </div>
    </form>
@endsection
