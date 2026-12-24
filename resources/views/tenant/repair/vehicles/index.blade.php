@extends('layouts.app')
@section('title', 'Vehicles - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-2xl font-semibold text-slate-900">Vehicles</h1><p class="mt-1 text-sm text-slate-500">Registered vehicles for service.</p></div>
    @if ($tenantContext->hasPermission('repair.vehicles.manage'))
        <a href="{{ route('repair.vehicles.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Register vehicle</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Registration</th><th class="px-4 py-3">Make/Model</th><th class="px-4 py-3">Year</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Odometer</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($vehicles as $v)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $v->registration_number }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $v->make }} {{ $v->model }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $v->year }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $v->customer?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $v->odometer }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No vehicles yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
