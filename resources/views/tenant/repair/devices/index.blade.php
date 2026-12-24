@extends('layouts.app')
@section('title', 'Repair devices - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-2xl font-semibold text-slate-900">Repair devices</h1><p class="mt-1 text-sm text-slate-500">Registered devices for repair.</p></div>
    @if ($tenantContext->hasPermission('repair.devices.create'))
        <a href="{{ route('repair.devices.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Register device</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Type</th><th class="px-4 py-3">Brand/Model</th><th class="px-4 py-3">Serial/IMEI</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Condition</th><th class="px-4 py-3"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($devices as $d)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $d->device_type }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $d->brand }} {{ $d->model }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $d->serial_imei }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $d->customer?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $d->condition }}</td>
                    <td class="px-4 py-3 text-right">@if ($tenantContext->hasPermission('repair.devices.edit'))<a href="{{ route('repair.devices.edit', $d) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No devices yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
