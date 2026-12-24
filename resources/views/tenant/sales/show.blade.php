@extends($layout ?? 'layouts.app')

@section('title', 'Sale '.$sale->invoice_number.' - '.$business->name)

@section('content')
    @php
        $statusBadge = match ($sale->status) {
            'completed' => 'bg-emerald-50 text-emerald-700',
            'partially_refunded' => 'bg-amber-50 text-amber-700',
            default => 'bg-red-50 text-red-700',
        };
        $refundable = round((float) $sale->paid_total - (float) $sale->refunded_total, 2);
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ $tenantContext->isPosInterface() ? route('pos.sales') : route('sales.index') }}" class="text-sm text-slate-500 hover:underline">&larr; {{ $tenantContext->isPosInterface() ? 'Sales history' : 'All sales' }}</a>
            <h1 class="mt-1 flex items-center gap-2 text-2xl font-semibold text-slate-900">
                {{ $sale->invoice_number }}
                <span class="rounded-full px-2 py-0.5 text-xs font-medium capitalize {{ $statusBadge }}">{{ str_replace('_', ' ', $sale->status) }}</span>
            </h1>
            <p class="mt-1 text-sm text-slate-500">{{ $sale->sold_at?->format('Y-m-d H:i') }} &middot; {{ $sale->branch?->name }} &middot; {{ $sale->user?->name }}</p>
        </div>
        <a href="{{ route('sales.receipt', $sale) }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">View receipt</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3 text-right">Price</th>
                            <th class="px-4 py-3 text-right">Qty</th>
                            <th class="px-4 py-3 text-right">Discount</th>
                            <th class="px-4 py-3 text-right">Tax</th>
                            <th class="px-4 py-3 text-right">Line total</th>
                            <th class="px-4 py-3 text-right">Returned</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($sale->items as $item)
                            @php $returned = (float) ($returnedQty[$item->id] ?? 0); @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900">{{ $item->product_name }}</p>
                                    <p class="text-xs text-slate-500">{{ $item->sku }}</p>
                                </td>
                                <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $item->unit_price, 2) }}</td>
                                <td class="px-4 py-3 text-right text-slate-700">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unit }}</td>
                                <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $item->discount_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $item->tax_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right font-medium text-slate-900">{{ number_format((float) $item->line_total, 2) }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ $returned > 0 ? rtrim(rtrim(number_format($returned, 3), '0'), '.') : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($sale->returns->isNotEmpty())
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">Returns and refunds</h2>
                    <div class="mt-3 space-y-4">
                        @foreach ($sale->returns as $return)
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3 text-sm">
                                <div class="flex flex-wrap justify-between gap-2">
                                    <p class="font-medium text-slate-900">{{ $return->return_number }} &middot; {{ $return->returned_at?->format('Y-m-d H:i') }}</p>
                                    <p class="font-semibold text-slate-900">-{{ number_format((float) $return->total, 2) }} {{ $business->currency }}</p>
                                </div>
                                <ul class="mt-2 space-y-1 text-xs text-slate-600">
                                    @foreach ($return->items as $returnItem)
                                        <li>{{ $returnItem->product_name }} &times; {{ rtrim(rtrim(number_format((float) $returnItem->quantity, 3), '0'), '.') }} &middot; {{ number_format((float) $returnItem->line_total, 2) }}</li>
                                    @endforeach
                                </ul>
                                @php $refund = $sale->refunds->firstWhere('return_id', $return->id); @endphp
                                @if ($refund)
                                    <p class="mt-2 text-xs text-slate-500">
                                        Refund {{ $refund->refund_number }} &middot; {{ $methods[$refund->method] ?? $refund->method }} &middot; {{ number_format((float) $refund->amount, 2) }}
                                    </p>
                                @endif
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $return->restocked ? 'Items returned to stock.' : 'Items not returned to stock.' }}
                                    @if ($return->reason) &middot; {{ $return->reason }} @endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($tenantContext->hasPermission('sales.refund') && ! $sale->isFullyRefunded() && $refundable > 0)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">Return items and refund</h2>
                    <p class="mt-1 text-sm text-slate-500">Refundable paid amount: <span class="font-medium text-slate-700">{{ number_format($refundable, 2) }} {{ $business->currency }}</span></p>
                    @if ((float) $sale->due_total > 0)
                        <p class="mt-1 text-xs text-slate-500">Due balance: <span class="font-medium text-slate-700">{{ number_format((float) $sale->due_total, 2) }} {{ $business->currency }}</span>. Returned items first reduce the due balance. Only the rest is paid back.</p>
                    @endif

                    <form method="POST" action="{{ route('sales.refund', $sale) }}" class="mt-4 space-y-4"
                          data-confirm="Record this return and refund? The refund cannot be undone.">
                        @csrf
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 text-sm">
                                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="px-3 py-2">Product</th>
                                        <th class="px-3 py-2 text-right">Sold</th>
                                        <th class="px-3 py-2 text-right">Already returned</th>
                                        <th class="px-3 py-2 text-right">Qty to return</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($sale->items as $item)
                                        @php
                                            $returned = (float) ($returnedQty[$item->id] ?? 0);
                                            $remaining = round((float) $item->quantity - $returned, 3);
                                        @endphp
                                        <tr>
                                            <td class="px-3 py-2 text-slate-800">{{ $item->product_name }}</td>
                                            <td class="px-3 py-2 text-right text-slate-600">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }}</td>
                                            <td class="px-3 py-2 text-right text-slate-600">{{ rtrim(rtrim(number_format($returned, 3), '0'), '.') }}</td>
                                            <td class="px-3 py-2 text-right">
                                                @if ($remaining > 0.0005)
                                                    <input name="items[{{ $item->id }}]" type="number" step="0.001" min="0" max="{{ $remaining }}" value="0"
                                                           class="w-24 rounded-lg border border-slate-300 px-2 py-1 text-right text-sm focus:border-slate-900 focus:outline-none">
                                                @else
                                                    <span class="text-xs text-slate-400">All returned</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label for="refund_method" class="block text-xs font-medium text-slate-600">Refund method</label>
                                <select id="refund_method" name="method" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                                    @foreach ($methods as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="refund_reason" class="block text-xs font-medium text-slate-600">Reason (optional)</label>
                                <input id="refund_reason" name="reason" type="text" maxlength="255" value="{{ old('reason') }}"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div class="flex items-end">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="restock" value="1" checked class="rounded border-slate-300">
                                    Put items back in stock
                                </label>
                            </div>
                        </div>

                        <button type="submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Record return and refund</button>
                    </form>
                </div>
            @endif
        </div>

        <div class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm text-sm">
                <dl class="space-y-2">
                    <div class="flex justify-between text-slate-600"><dt>Subtotal</dt><dd>{{ number_format((float) $sale->subtotal, 2) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>Discount</dt><dd>-{{ number_format((float) $sale->discount_total, 2) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>Tax</dt><dd>{{ number_format((float) $sale->tax_total, 2) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-100 pt-2 text-base font-semibold text-slate-900"><dt>Total</dt><dd>{{ number_format((float) $sale->total, 2) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>Paid</dt><dd>{{ number_format((float) $sale->paid_total, 2) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>Due</dt><dd>{{ number_format((float) $sale->due_total, 2) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>Refunded</dt><dd>{{ number_format((float) $sale->refunded_total, 2) }}</dd></div>
                </dl>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm text-sm">
                <h2 class="text-sm font-semibold text-slate-900">Payments</h2>
                <ul class="mt-2 space-y-1 text-slate-600">
                    @foreach ($sale->payments as $payment)
                        <li class="flex justify-between">
                            <span>{{ $methods[$payment->method] ?? $payment->method }}</span>
                            <span>{{ number_format((float) $payment->amount, 2) }}</span>
                        </li>
                    @endforeach
                </ul>
                <h2 class="mt-4 text-sm font-semibold text-slate-900">Details</h2>
                <dl class="mt-2 space-y-1 text-slate-600">
                    <div class="flex justify-between gap-3"><dt>Customer</dt><dd class="text-right">{{ $sale->customer?->name ?? 'Walk-in' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Branch</dt><dd class="text-right">{{ $sale->branch?->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>Cashier</dt><dd class="text-right">{{ $sale->user?->name }}</dd></div>
                </dl>
                @if ($sale->note)
                    <p class="mt-3 rounded-lg bg-slate-50 p-2 text-xs text-slate-600">{{ $sale->note }}</p>
                @endif
            </div>
        </div>
    </div>
@endsection
