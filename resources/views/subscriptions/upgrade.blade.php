@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <p class="font-semibold">Upgrade required</p>
        <p class="mt-1">
            @if ($feature !== '')
                The "{{ $feature }}" feature is not included in your current plan.
            @else
                Your current plan does not include this feature.
            @endif
            Choose a plan below that includes it.
        </p>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
        @foreach ($plans as $plan)
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-semibold text-slate-900">{{ $plan->name }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $plan->description }}</p>
                <p class="mt-3 text-2xl font-bold text-slate-900">${{ number_format((float) $plan->monthly_price, 2) }}<span class="text-sm font-normal text-slate-500">/month</span></p>
                <ul class="mt-3 space-y-1 text-sm text-slate-700">
                    @foreach (($plan->features ?? []) as $featureName)
                        <li>{{ $featureName }}</li>
                    @endforeach
                </ul>
                @if ($isOwner)
                    <form method="POST" action="{{ route('subscription.select') }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                        <input type="hidden" name="billing_cycle" value="monthly">
                        <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                            Select plan
                        </button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>

    @if (! $isOwner)
        <p class="text-sm text-slate-500">Only the business owner can change the subscription.</p>
    @endif
</div>
@endsection