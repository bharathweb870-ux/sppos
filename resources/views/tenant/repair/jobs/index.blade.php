@extends('layouts.app')
@section('title', 'Repair jobs - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-2xl font-semibold text-slate-900">Repair jobs</h1><p class="mt-1 text-sm text-slate-500">Track device and vehicle repairs.</p></div>
    @if ($tenantContext->hasPermission('repair.jobs.create'))
        <a href="{{ route('repair.jobs.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New repair job</a>
    @endif
</div>
<form method="GET" class="mb-4 flex gap-2">
    <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="">All statuses</option>
        @foreach ($statuses as $s)
            <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ $s }}</option>
        @endforeach
    </select>
    <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium">Filter</button>
</form>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Job #</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Device/Vehicle</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3 text-right">Due</th><th class="px-4 py-3"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($jobs as $job)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $job->job_number }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $job->job_type }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $job->device?->device_type ?? $job->vehicle?->registration_number ?? '-' }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $job->customer?->name ?? '-' }}</td>
                    <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium bg-slate-100 text-slate-700">{{ $job->status }}</span></td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $job->total, 2) }}</td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $job->due_total, 2) }}</td>
                    <td class="px-4 py-3 text-right"><a href="{{ route('repair.jobs.show', $job) }}" class="text-sm font-medium text-slate-700 hover:underline">View</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No repair jobs yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
