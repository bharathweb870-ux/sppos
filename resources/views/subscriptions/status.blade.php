@extends('layouts.app')

@section('title', 'Subscription status - '.config('app.name'))

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-[#0D1B6F]">Subscription status</h1>
    </div>

    <div class="max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @if ($subscription)
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Plan</dt>
                    <dd class="font-medium text-slate-900">{{ $subscription->plan->name ?? '—' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Status</dt>
                    <dd class="font-medium text-slate-900">{{ ucfirst($subscription->status) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Billing cycle</dt>
                    <dd class="font-medium text-slate-900">{{ ucfirst($subscription->billing_cycle) }}</dd>
                </div>
            </dl>
        @else
            <p class="text-sm text-slate-500">No subscription selected yet.</p>
        @endif

        @if ($payment)
            <div class="mt-4 border-t border-slate-100 pt-4 text-sm">
                <div class="flex justify-between">
                    <span class="text-slate-500">Latest payment</span>
                    <span class="font-medium text-slate-900">{{ $payment->invoice_number }} - {{ ucfirst($payment->status) }}</span>
                </div>
            </div>
        @endif

        <div class="mt-6">
            <a href="{{ route('subscription.index') }}" class="rounded-lg bg-[#FF6B00] px-4 py-2 text-sm font-semibold text-white hover:bg-orange-600">
                Choose or change plan
            </a>
        </div>
    </div>
@endsection