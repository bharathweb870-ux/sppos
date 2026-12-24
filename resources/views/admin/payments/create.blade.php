@extends('layouts.admin')

@section('title', 'Record payment - Platform Admin')
@section('heading', 'Record payment')

@section('content')
    <div class="mb-6">
        <a href="{{ route('admin.payments.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All payments</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Record a subscription payment</h1>
    </div>

    <form method="POST" action="{{ route('admin.payments.store') }}"
          class="grid max-w-3xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf

        <div>
            <label class="block text-sm font-medium text-slate-700">Business</label>
            <select name="business_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Select a business</option>
                @foreach ($businesses as $business)
                    <option value="{{ $business->id }}" @selected((int) old('business_id', $preselectedBusiness) === $business->id)>
                        {{ $business->name }} ({{ $business->currency }})
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Subscription (optional)</label>
            <select name="subscription_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">No subscription link</option>
                @foreach ($subscriptions as $subscription)
                    <option value="{{ $subscription->id }}" @selected((int) old('subscription_id') === $subscription->id)>
                        #{{ $subscription->id }} &middot; {{ $subscription->business?->name }} &middot; {{ $subscription->plan?->name }} ({{ $subscription->status }})
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Plan (optional)</label>
            <select name="plan_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Use subscription plan</option>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}" @selected((int) old('plan_id') === $plan->id)>{{ $plan->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Amount</label>
            <input name="amount" type="number" step="0.01" min="0" required value="{{ old('amount') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Currency</label>
            <input name="currency" type="text" maxlength="3" required value="{{ old('currency', 'USD') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Status</label>
            <select name="status" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="pending" @selected(old('status', 'pending') === 'pending')>Pending</option>
                <option value="paid" @selected(old('status') === 'paid')>Paid</option>
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Method</label>
            <select name="method" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Select a method</option>
                @foreach ($methods as $value => $label)
                    <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Paid at (for paid status)</label>
            <input name="paid_at" type="date" value="{{ old('paid_at') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Period start</label>
            <input name="period_start" type="date" value="{{ old('period_start') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Period end</label>
            <input name="period_end" type="date" value="{{ old('period_end') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Reference</label>
            <input name="reference" type="text" value="{{ old('reference') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Notes</label>
            <textarea name="notes" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('notes') }}</textarea>
        </div>

        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save payment</button>
        </div>
    </form>
@endsection
