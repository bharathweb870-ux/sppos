@extends('layouts.app')
@section('title', 'Appointments - '.$business->name)
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold text-slate-900">Appointments</h1>
    @if ($tenantContext->hasPermission('appointment.book'))
        <a href="{{ route('appointment.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New appointment</a>
    @endif
</div>
<form method="GET" class="mb-4 flex gap-2">
    <input type="date" name="date" value="{{ $date }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
    <select name="staff_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="">All staff</option>
        @foreach ($staffs as $s)
            <option value="{{ $s->id }}" {{ request('staff_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
        @endforeach
    </select>
    <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium">Filter</button>
</form>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Time</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Staff</th><th class="px-4 py-3">Service</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Price</th><th class="px-4 py-3"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($appointments as $a)
                <tr>
                    <td class="px-4 py-3 text-slate-700">{{ $a->start_at->format('H:i') }} - {{ $a->end_at->format('H:i') }}</td>
                    <td class="px-4 py-3 text-slate-900">{{ $a->customer?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $a->staff?->name }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $a->service?->name }}</td>
                    <td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">{{ $a->status }}</span></td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $a->price, 2) }}</td>
                    <td class="px-4 py-3 text-right"><a href="{{ route('appointment.show', $a) }}" class="text-sm font-medium text-slate-700 hover:underline">View</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No appointments.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
