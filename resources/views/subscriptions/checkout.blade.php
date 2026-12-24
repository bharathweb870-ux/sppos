@extends('layouts.app')

@section('title', 'Checkout - '.config('app.name'))

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-[#0D1B6F]">Payment checkout</h1>
        <p class="mt-1 text-sm text-slate-500">Complete payment to activate your subscription.</p>
    </div>

    <div class="max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <dl class="space-y-3 text-sm">
            <div class="flex justify-between">
                <dt class="text-slate-500">Selected package</dt>
                <dd class="font-medium text-slate-900">{{ $plan->name ?? '—' }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-slate-500">Billing cycle</dt>
                <dd class="font-medium text-slate-900">{{ ucfirst($subscription->billing_cycle) }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-slate-500">Package price</dt>
                <dd class="font-medium text-slate-900">{{ $currency }} {{ number_format((float) $payment->amount, 2) }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-slate-500">Tax</dt>
                <dd class="font-medium text-slate-900">{{ $currency }} {{ number_format($total - (float) $payment->amount, 2) }}</dd>
            </div>
            <div class="flex justify-between border-t border-slate-100 pt-3">
                <dt class="font-semibold text-slate-900">Total payable</dt>
                <dd class="font-semibold text-slate-900">{{ $currency }} {{ number_format($total, 2) }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-slate-500">Payment status</dt>
                <dd class="font-medium text-slate-900">{{ $payment ? ucfirst($payment->status) : 'Pending' }}</dd>
            </div>
        </dl>

        @if(!empty($payhere))
            <form method="POST" action="{{ $payhere['url'] }}" class="mt-6">
                @foreach($payhere as $key => $value)
                    @if($key !== 'url')
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                    Pay with PayHere
                </button>
            </form>
        @else
            <p class="mt-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                No payment gateway is configured. Your payment remains pending until it is confirmed by the platform administrator.
            </p>
        @endif

        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('subscription.callback') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Check payment status
            </a>
            <a href="{{ route('subscription.status') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Subscription status
            </a>
        </div>
    </div>
@endsection