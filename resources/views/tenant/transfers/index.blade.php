@extends('layouts.app')

@section('title', 'Stock transfers - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Stock transfers</h1>
            <p class="mt-1 text-sm text-slate-500">Move stock from one branch to another. Stock leaves the source and arrives at the target at the same time.</p>
        </div>
        @if ($tenantContext->hasPermission('inventory.transfer'))
            <a href="{{ route('transfers.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New transfer</a>
        @endif
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Transfer</th>
                    <th class="px-4 py-3">From</th>
                    <th class="px-4 py-3">To</th>
                    <th class="px-4 py-3 text-right">Items</th>
                    <th class="px-4 py-3">By</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($transfers as $transfer)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $transfer->transfer_number }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $transfer->fromBranch?->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $transfer->toBranch?->name }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $transfer->items_count }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $transfer->user?->name }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $transfer->transferred_at?->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('transfers.show', $transfer) }}" class="text-sm font-medium text-slate-700 hover:underline">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No stock transfers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $transfers->links() }}</div>
@endsection
