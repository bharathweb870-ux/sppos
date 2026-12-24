@extends('layouts.app')
@section('title', 'Service history - '.$business->name)
@section('content')
<div class="mb-4">
    <a href="{{ route('service.jobs.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Jobs</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Service history: {{ $customer->name }}</h1>
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Job #</th><th class="px-4 py-3">Service</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3">Date</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($jobs as $job)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900"><a href="{{ route('service.jobs.show', $job) }}" class="hover:underline">{{ $job->job_number }}</a></td>
                    <td class="px-4 py-3 text-slate-600">{{ $job->service?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $job->status }}</td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $job->total, 2) }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $job->created_at?->format('Y-m-d') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No service history.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
