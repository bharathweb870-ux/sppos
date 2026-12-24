@extends('layouts.app')
@section('title', 'Service catalogue - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Service catalogue</h1>
        <p class="mt-1 text-sm text-slate-500">Services offered by this business.</p>
    </div>
    @if ($tenantContext->hasPermission('service.catalogue.manage'))
        <a href="{{ route('service.catalogue.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add service</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Code</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Category</th><th class="px-4 py-3 text-right">Base price</th><th class="px-4 py-3">Duration</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($items as $item)
                <tr>
                    <td class="px-4 py-3 text-slate-600">{{ $item->code }}</td>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $item->name }}<div class="text-xs text-slate-500">{{ $item->description }}</div></td>
                    <td class="px-4 py-3 text-slate-600">{{ $item->category }}</td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $item->base_price, 2) }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $item->duration_minutes }} min</td>
                    <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $item->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $item->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="px-4 py-3 text-right">
                        @if ($tenantContext->hasPermission('service.catalogue.manage'))
                            <a href="{{ route('service.catalogue.edit', $item) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            <form method="POST" action="{{ route('service.catalogue.destroy', $item) }}" class="inline" onsubmit="return confirm('Delete this service?')">@csrf @method('DELETE')<button class="ml-2 text-sm font-medium text-red-600 hover:underline">Delete</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No services yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
