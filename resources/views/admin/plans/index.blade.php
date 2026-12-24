@extends('layouts.admin')

@section('title', 'Subscription plans - Platform Admin')
@section('heading', 'Subscription plans')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Subscription plans</h1>
            <p class="mt-1 text-sm text-slate-500">Plans and limits used for all businesses.</p>
        </div>
        <a href="{{ route('admin.plans.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New plan</a>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Plan</th>
                    <th class="px-4 py-3 text-right">Monthly</th>
                    <th class="px-4 py-3 text-right">Annual</th>
                    <th class="px-4 py-3 text-right">Trial days</th>
                    <th class="px-4 py-3">Limits (branches / employees / products)</th>
                    <th class="px-4 py-3 text-right">Subscriptions</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($plans as $plan)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $plan->name }}</p>
                            <p class="text-xs text-slate-500">{{ $plan->slug }}</p>
                        </td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $plan->monthly_price, 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $plan->annual_price, 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $plan->trial_days }}</td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $plan->max_branches ?? '∞' }} / {{ $plan->max_employees ?? '∞' }} / {{ $plan->max_products ?? '∞' }}
                        </td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $plan->subscriptions_count }}</td>
                        <td class="px-4 py-3">
                            @if ($plan->is_active)
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Active</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Inactive</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.plans.edit', $plan) }}" class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
