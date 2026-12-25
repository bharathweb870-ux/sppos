@extends(app(\App\Tenancy\TenantContext::class)->isPosInterface() || session('pos_mode', false) ? 'layouts.pos' : 'layouts.app')

@section('title', 'Restaurant order')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('restaurant.index', ['branch_id' => $order->branch_id]) }}" class="text-sm text-blue-600 hover:underline">&larr; Back to restaurant</a>
        <h1 class="text-2xl font-semibold text-slate-900">Order {{ $order->order_number ?: '#'.$order->id }}</h1>
    </div>

    @if (session('status'))
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded border border-rose-200 bg-rose-50 px-4 py-2 text-sm text-rose-700">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="grid gap-2 text-sm sm:grid-cols-2">
                    <div><span class="text-slate-500">Type:</span> {{ $order->orderTypeLabel() }}</div>
                    <div><span class="text-slate-500">Status:</span> {{ ucfirst($order->status) }}</div>
                    <div><span class="text-slate-500">Table:</span> {{ $order->table?->name ?? '-' }}</div>
                    <div><span class="text-slate-500">Waiter:</span> {{ $order->waiter?->name ?? '-' }}</div>
                    <div><span class="text-slate-500">Customer:</span> {{ $order->customer_name ?? '-' }}</div>
                    <div><span class="text-slate-500">Phone:</span> {{ $order->customer_phone ?? '-' }}</div>
                    <div><span class="text-slate-500">Delivery:</span> {{ $order->delivery_address ?? '-' }}</div>
                    <div><span class="text-slate-500">Bill:</span> {{ $order->bill_status }}</div>
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold text-slate-900">Items</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-3 py-2">Item</th>
                                <th class="px-3 py-2">Qty</th>
                                <th class="px-3 py-2">Price</th>
                                <th class="px-3 py-2">Modifiers</th>
                                <th class="px-3 py-2">Status</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($order->orderItems as $item)
                                <tr class="border-t border-slate-100">
                                    <td class="px-3 py-2">
                                        {{ $item->product_name }}
                                        @if ($item->notes)<div class="text-xs text-slate-500">{{ $item->notes }}</div>@endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <form method="POST" action="{{ route('restaurant.orders.items.update', [$order, $item]) }}" class="flex gap-1">
                                            @csrf @method('PUT')
                                            <input name="quantity" type="number" step="0.001" min="0.001" value="{{ (float) $item->quantity }}" class="w-20 rounded border border-slate-300 px-1 py-0.5 text-xs">
                                            <button class="rounded border border-slate-300 px-1 py-0.5 text-xs">Save</button>
                                        </form>
                                    </td>
                                    <td class="px-3 py-2">{{ number_format((float) $item->unit_price, 2) }}</td>
                                    <td class="px-3 py-2 text-xs">
                                        @foreach ((array) $item->modifiers as $modifier)
                                            <div>{{ $modifier['group_name'] }}: {{ $modifier['option_name'] }} (+{{ number_format((float) $modifier['price_adjustment'], 2) }})</div>
                                        @endforeach
                                    </td>
                                    <td class="px-3 py-2">{{ ucfirst($item->kitchen_status) }}</td>
                                    <td class="px-3 py-2">
                                        <form method="POST" action="{{ route('restaurant.orders.items.destroy', [$order, $item]) }}" onsubmit="return confirm('Remove this item?')">
                                            @csrf @method('DELETE')
                                            <button class="text-xs text-rose-600 hover:underline">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <form method="POST" action="{{ route('restaurant.orders.items.store', $order) }}" class="mt-4 grid gap-2 md:grid-cols-4">
                    @csrf
                    <select name="product_id" class="rounded border border-slate-300 px-3 py-2 text-sm md:col-span-2">
                        <option value="">Add product</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }} ({{ number_format((float) $product->selling_price, 2) }})</option>
                        @endforeach
                    </select>
                    <input name="quantity" type="number" step="0.001" min="0.001" value="1" class="rounded border border-slate-300 px-3 py-2 text-sm">
                    <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Add item</button>
                    <div class="md:col-span-4">
                        <select name="modifiers[]" multiple class="w-full rounded border border-slate-300 px-3 py-2 text-sm" size="4">
                            @foreach ($modifierGroups as $group)
                                <optgroup label="{{ $group->name }}">
                                    @foreach ($group->options as $option)
                                        <option value="{{ $option->id }}">{{ $option->name }} (+{{ number_format((float) $option->price_adjustment, 2) }})</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <input name="notes" placeholder="Notes" class="rounded border border-slate-300 px-3 py-2 text-sm md:col-span-4">
                </form>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold text-slate-900">KOT tickets</h2>
                <div class="mt-2 space-y-2">
                    @foreach ($order->tickets as $ticket)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-200 px-3 py-2 text-sm">
                            <div>
                                <span class="font-medium">{{ $ticket->ticket_number }}</span>
                                <span class="text-slate-500">· {{ ucfirst($ticket->status) }}</span>
                                <span class="text-slate-500">· {{ $ticket->items->count() }} items</span>
                            </div>
                            <div class="flex gap-2">
                                <a class="text-blue-600 hover:underline" target="_blank" href="{{ route('restaurant.orders.kot', ['order' => $order, 'ticket' => $ticket->id, 'width' => 80]) }}">Print</a>
                                @foreach (['accept', 'prepare', 'ready', 'serve'] as $action)
                                    <form method="POST" action="{{ route('restaurant.kitchen.tickets.transition', [$ticket, $action]) }}">
                                        @csrf
                                        <button class="rounded border border-slate-300 px-2 py-1 text-xs">{{ ucfirst($action) }}</button>
                                    </form>
                                @endforeach
                                <form method="POST" action="{{ route('restaurant.kitchen.tickets.transition', [$ticket, 'cancel']) }}">
                                    @csrf
                                    <input type="hidden" name="reason" value="Cancelled from order">
                                    <button class="rounded border border-rose-300 px-2 py-1 text-xs text-rose-700">Cancel</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
                <form method="POST" action="{{ route('restaurant.orders.send', $order) }}" class="mt-3">
                    @csrf
                    <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Send unsent items to kitchen</button>
                </form>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold text-slate-900">Totals</h2>
                <dl class="mt-2 space-y-1 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ number_format((float) $order->subtotal, 2) }}</dd></div>
                    <div class="flex justify-between"><dt>Discount</dt><dd>{{ number_format((float) $order->discount_total, 2) }}</dd></div>
                    <div class="flex justify-between"><dt>Tax</dt><dd>{{ number_format((float) $order->tax_total, 2) }}</dd></div>
                    <div class="flex justify-between"><dt>Service</dt><dd>{{ number_format((float) $order->service_charge_amount, 2) }}</dd></div>
                    <div class="flex justify-between"><dt>Delivery</dt><dd>{{ number_format((float) $order->delivery_fee, 2) }}</dd></div>
                    <div class="flex justify-between font-semibold"><dt>Total</dt><dd>{{ number_format((float) $order->total, 2) }}</dd></div>
                    <div class="flex justify-between"><dt>Paid</dt><dd>{{ number_format((float) $order->paid_total, 2) }}</dd></div>
                    <div class="flex justify-between"><dt>Due</dt><dd>{{ number_format((float) $order->due_total, 2) }}</dd></div>
                </dl>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold text-slate-900">Actions</h2>
                <div class="mt-3 space-y-3">
                    <form method="POST" action="{{ route('restaurant.orders.assign_waiter', $order) }}" class="space-y-2">
                        @csrf
                        <select name="waiter_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            @foreach ($waiters as $waiter)
                                <option value="{{ $waiter->id }}" @selected($order->waiter_id === $waiter->id)>{{ $waiter->name }}</option>
                            @endforeach
                        </select>
                        <input name="reason" placeholder="Reason" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <button class="w-full rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Assign waiter</button>
                    </form>

                    <form method="POST" action="{{ route('restaurant.orders.transfer', $order) }}" class="space-y-2">
                        @csrf
                        <select name="target_table_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Transfer to table</option>
                            @foreach ($tables->where('status', 'free') as $table)
                                <option value="{{ $table->id }}">{{ $table->name }}</option>
                            @endforeach
                        </select>
                        <button class="w-full rounded border border-slate-300 px-3 py-2 text-sm">Transfer table</button>
                    </form>

                    <form method="POST" action="{{ route('restaurant.orders.merge', $order) }}" class="space-y-2">
                        @csrf
                        <input name="target_order_id" type="number" placeholder="Target order ID" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <button class="w-full rounded border border-slate-300 px-3 py-2 text-sm">Merge into target</button>
                    </form>

                    <form method="POST" action="{{ route('restaurant.orders.cancel', $order) }}" class="space-y-2">
                        @csrf
                        <input name="reason" placeholder="Cancellation reason" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <button class="w-full rounded border border-rose-300 px-3 py-2 text-sm text-rose-700" onclick="return confirm('Cancel this order?')">Cancel order</button>
                    </form>
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold text-slate-900">Billing</h2>
                <form method="POST" action="{{ route('restaurant.orders.bill', $order) }}" class="space-y-2">
                    @csrf
                    <input name="discount" type="number" step="0.01" min="0" placeholder="Order discount" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    <input name="delivery_fee" type="number" step="0.01" min="0" placeholder="Delivery fee" value="{{ (float) $order->delivery_fee }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    <button class="w-full rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Generate / refresh bill</button>
                </form>

                <form method="POST" action="{{ route('restaurant.orders.split', $order) }}" class="mt-3 space-y-2">
                    @csrf
                    <input name="parts" type="number" min="2" max="20" value="2" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    <input name="guest_prefix" value="Guest" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    <button class="w-full rounded border border-slate-300 px-3 py-2 text-sm">Split bill equally</button>
                </form>

                <form method="POST" action="{{ route('restaurant.orders.pay', $order) }}" class="mt-3 space-y-2">
                    @csrf
                    <select name="bill_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Whole sale / no split bill</option>
                        @foreach ($order->bills as $bill)
                            <option value="{{ $bill->id }}">{{ $bill->guest_label ?: $bill->bill_number }} (due {{ number_format((float) $bill->due_total, 2) }})</option>
                        @endforeach
                    </select>
                    <select name="payment_methods[]" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="cash">Cash</option>
                        <option value="card">Card</option>
                        <option value="digital">Digital</option>
                        <option value="bank_transfer">Bank transfer</option>
                    </select>
                    <input name="payment_amounts[]" type="number" step="0.01" min="0" placeholder="Amount" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    <input name="payment_references[]" placeholder="Reference" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    <button class="w-full rounded bg-emerald-600 px-3 py-2 text-sm font-medium text-white">Record payment</button>
                </form>

                <div class="mt-3 space-y-1 text-xs text-slate-600">
                    @foreach ($order->bills as $bill)
                        <div>{{ $bill->bill_number }} · {{ $bill->guest_label }} · {{ $bill->status }} · due {{ number_format((float) $bill->due_total, 2) }}</div>
                    @endforeach
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold text-slate-900">Receipt</h2>
                @php $sale = \App\Models\Sale::query()->withoutGlobalScope('business')->where('kitchen_order_id', $order->id)->first(); @endphp
                @if ($sale)
                    <a class="text-blue-600 hover:underline" target="_blank" href="{{ route('sales.receipt', $sale) }}">Open receipt</a>
                @else
                    <p class="text-sm text-slate-500">Generate a bill first.</p>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection