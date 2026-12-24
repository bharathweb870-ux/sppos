@extends('layouts.app')
@section('title', 'Staff performance - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Staff performance</h1>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Staff ID</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Completed</th><th class="px-4 py-3 text-right">Revenue</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($rows as $r)
                <tr><td class="px-4 py-3 text-slate-900">{{ $r->appointment_staff_id }}</td><td class="px-4 py-3 text-slate-600">{{ $r->total }}</td><td class="px-4 py-3 text-slate-600">{{ $r->completed }}</td><td class="px-4 py-3 text-right text-slate-700">{{ number_format((float)$r->revenue,2) }}</td></tr>
            @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No data.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
