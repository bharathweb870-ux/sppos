@extends('layouts.app')

@section('title', 'Purchase order '.$order->po_number.' - '.$business->name)

@section('content')
    @php
        $statusBadge = match ($order->status) {
            'received' => 'bg-emerald-50 text-emerald-700',
            'partially_received' => 'bg-amber-50 text-amber-700',
            'cancelled' => 'bg-red-50 text-red-700',
            default => 'bg-slate-100 text-slate-600',
        };
    @endphp

    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('purchase-orders.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All purchase orders</a>
            <h1 class="mt-1 flex items-center gap-2 text-2xl font-semibold text-slate-900">
                {{ $order->po_number }}
                <span class="rounded-full px-2 py-0.5 text-xs font-medium capitalize {{ $statusBadge }}">{{ str_replace('_', ' ', $order->status) }}</span>
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $order->branch?->name }} &middot; {{ $order->supplier?->name ?? 'No supplier' }} &middot; Created by {{ $order->user?->name }} on {{ $order->created_at?->format('Y-m-d H:i') }}
            </p>
            @if ($order->status === 'received')
                <p class="mt-1 text-sm text-emerald-700">Received by {{ $order->receiver?->name }} on {{ $order->received_at?->format('Y-m-d H:i') }}. Stock was added to {{ $order->branch?->name }}.</p>
            @elseif ($order->status === 'partially_received')
                <p class="mt-1 text-sm text-amber-700">Partially received. Last receipt by {{ $order->receiver?->name }} on {{ $order->received_at?->format('Y-m-d H:i') }}. Receive the rest when it arrives.</p>
            @elseif ($order->status === 'cancelled' && $order->received_at)
                <p class="mt-1 text-sm text-slate-500">Cancelled after a partial receipt. Received quantities stay in stock and no more goods are expected.</p>
            @endif
            @if ($order->status === 'received' && $tenantContext->hasPermission('inventory.view'))
                <p class="mt-1 text-xs text-slate-500">Stock movements for this order are in the <a href="{{ route('inventory.movements', ['q' => '']) }}" class="font-medium text-slate-700 hover:underline">stock history</a>.</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($order->isDraft() && $tenantContext->hasPermission('purchases.edit'))
                <a href="{{ route('purchase-orders.edit', $order) }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Edit</a>
            @endif
        </div>
    </div>

    <div class="max-w-4xl space-y-6">
        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Product</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3 text-right">Ordered</th>
                        <th class="px-4 py-3 text-right">Received</th>
                        <th class="px-4 py-3 text-right">Remaining</th>
                        <th class="px-4 py-3 text-right">Unit cost</th>
                        <th class="px-4 py-3 text-right">Line total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($order->items as $item)
                        @php
                            $remaining = (float) $item->remainingQuantity();
                            $fullyReceived = $remaining <= 0.0005;
                        @endphp
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-900">{{ $item->product_name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $item->sku }}</td>
                            <td class="px-4 py-3 text-right text-slate-700">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unit }}</td>
                            <td class="px-4 py-3 text-right font-medium {{ (float) $item->received_quantity > 0 ? 'text-emerald-700' : 'text-slate-500' }}">
                                {{ rtrim(rtrim(number_format((float) $item->received_quantity, 3), '0'), '.') }}
                            </td>
                            <td class="px-4 py-3 text-right {{ $fullyReceived ? 'text-slate-500' : 'text-amber-700' }}">
                                {{ $fullyReceived ? '0' : rtrim(rtrim(number_format($remaining, 3), '0'), '.') }}
                            </td>
                            <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $item->unit_cost, 2) }}</td>
                            <td class="px-4 py-3 text-right font-medium text-slate-900">{{ number_format((float) $item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-50">
                    <tr>
                        <td colspan="6" class="px-4 py-3 text-right text-sm font-semibold text-slate-900">Total ({{ $business->currency }})</td>
                        <td class="px-4 py-3 text-right text-base font-semibold text-slate-900">{{ number_format((float) $order->total, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($order->note)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm text-slate-600 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Note</p>
                <p class="mt-1">{{ $order->note }}</p>
            </div>
        @endif

        @if ($order->canReceive() && $tenantContext->hasPermission('purchases.edit'))
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Receive goods</h2>
                <p class="mt-1 text-sm text-slate-500">Enter the quantity that arrived now for each item. The received quantities are added to the stock of {{ $order->branch?->name }}. You cannot undo this.</p>

                <form method="POST" action="{{ route('purchase-orders.receive', $order) }}" class="mt-4 space-y-4">
                    @csrf
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-3 py-2">Product</th>
                                    <th class="px-3 py-2 text-right">Remaining</th>
                                    <th class="px-3 py-2 text-right">Receive now</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($order->items as $item)
                                    @php
                                        $remaining = (float) $item->remainingQuantity();
                                        $fullyReceived = $remaining <= 0.0005;
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-2 text-slate-800">{{ $item->product_name }}</td>
                                        <td class="px-3 py-2 text-right text-slate-600">{{ $fullyReceived ? 'All received' : rtrim(rtrim(number_format($remaining, 3), '0'), '.') }}</td>
                                        <td class="px-3 py-2 text-right">
                                            @if ($fullyReceived)
                                                <span class="text-xs text-slate-400">-</span>
                                            @else
                                                <input name="items[{{ $item->id }}]" type="number" step="0.001" min="0" max="{{ $remaining }}"
                                                       value="{{ old('items.'.$item->id, rtrim(rtrim(number_format($remaining, 3), '0'), '.')) }}"
                                                       class="w-28 rounded-lg border border-slate-300 px-2 py-1 text-right text-sm focus:border-slate-900 focus:outline-none">
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                            data-confirm="Receive the goods for purchase order {{ $order->po_number }} now? The quantities you entered are added to stock and this cannot be undone.">
                        Receive purchase order
                    </button>
                </form>
            </div>
        @endif

        @if ($order->canCancel() && $tenantContext->hasPermission('purchases.edit'))
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Cancel order</h2>
                <p class="mt-1 text-sm text-slate-500">
                    @if ($order->isPartiallyReceived())
                        Cancel the remaining goods. Received quantities stay in stock.
                    @else
                        Cancelling keeps the order for history and does not change stock.
                    @endif
                </p>
                <form method="POST" action="{{ route('purchase-orders.cancel', $order) }}" class="mt-3"
                      data-confirm="Cancel purchase order {{ $order->po_number }}?">
                    @csrf
                    <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        {{ $order->isPartiallyReceived() ? 'Cancel remaining goods' : 'Cancel order' }}
                    </button>
                </form>
            </div>
        @endif

        @if ($order->isDraft() && $tenantContext->hasPermission('purchases.delete'))
            <div class="rounded-2xl border border-red-200 bg-red-50 p-5">
                <h2 class="text-sm font-semibold text-red-900">Delete this draft</h2>
                <form method="POST" action="{{ route('purchase-orders.destroy', $order) }}" class="mt-3"
                      data-confirm="Delete draft purchase order {{ $order->po_number }}? This cannot be undone.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete draft</button>
                </form>
            </div>
        @endif
    </div>
@endsection
