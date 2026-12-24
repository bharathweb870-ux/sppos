@extends('layouts.app')

@section('title', 'Choose your subscription - '.config('app.name'))

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-[#0D1B6F]">Choose your subscription</h1>
        <p class="mt-1 text-sm text-slate-500">Select a plan for {{ $business->name }}. Prices and limits come from your available plans.</p>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        @foreach ($plans as $plan)
            @php
                $monthly = (float) $plan->monthly_price;
                $annual = (float) $plan->annual_price;
                $savings = $monthly > 0 ? max(0, ($monthly * 12) - $annual) : 0;
            @endphp
            <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4">
                    <h2 class="text-lg font-semibold text-[#0D1B6F]">{{ $plan->name }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $plan->description }}</p>
                </div>

                <div class="mb-4">
                    <div class="text-3xl font-bold text-slate-900">
                        {{ $currency }} {{ number_format($monthly, 2) }}
                        <span class="text-sm font-medium text-slate-500">/month</span>
                    </div>
                    <div class="text-sm text-slate-500">
                        {{ $currency }} {{ number_format($annual, 2) }} billed annually
                        @if ($savings > 0)
                            <span class="ml-2 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">
                                Save {{ $currency }} {{ number_format($savings, 2) }}
                            </span>
                        @endif
                    </div>
                </div>

                <ul class="mb-6 space-y-2 text-sm text-slate-700">
                    <li>Branches: {{ $plan->max_branches ?? 'Unlimited' }}</li>
                    <li>Employees: {{ $plan->max_employees ?? 'Unlimited' }}</li>
                    <li>Products: {{ $plan->max_products ?? 'Unlimited' }}</li>
                    @foreach ($plan->features ?? [] as $feature)
                        <li>Included: {{ $feature }}</li>
                    @endforeach
                </ul>

                <form method="POST" action="{{ route('subscription.select') }}" class="mt-auto space-y-3">
                    @csrf
                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Billing cycle</label>
                        <select name="billing_cycle" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
                            <option value="monthly">Monthly ({{ $currency }} {{ number_format($monthly, 2) }})</option>
                            <option value="annual">Annual ({{ $currency }} {{ number_format($annual, 2) }})</option>
                        </select>
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-[#FF6B00] px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-600">
                        Select Plan
                    </button>
                </form>
            </div>
        @endforeach
    </div>
@endsection