@extends(app(\App\Tenancy\TenantContext::class)->isPosInterface() || session('pos_mode', false) ? 'layouts.pos' : 'layouts.app')

@section('title', 'Waiter orders')

@section('content')
<div class="space-y-4">
    <h1 class="text-2xl font-semibold text-slate-900">Waiter orders</h1>
    <p class="text-sm text-slate-500">Create and manage restaurant orders for this branch.</p>

    <form method="POST" action="{{ route('restaurant.orders.store') }}" class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 md:grid-cols-4">
        @csrf
        <input type="hidden" name="branch_id" value="{{ $branchId }}">
        <select name="order_type" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <option value="dine_in">Dine in</option>
            <option value="takeaway">Takeaway</option>
            <option value="delivery">Delivery</option>
        </select>
        <select name="restaurant_table_id" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <option value="">Table</option>
            @foreach ($tables->where('status', 'free') as $table)
                <option value="{{ $table->id }}">{{ $table->name }}</option>
            @endforeach
        </select>
        <select name="waiter_id" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <option value="">Waiter</option>
            @foreach ($waiters as $waiter)
                <option value="{{ $waiter->id }}">{{ $waiter->name }}</option>
            @endforeach
        </select>
        <input name="customer_name" placeholder="Customer" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <input name="customer_phone" placeholder="Phone" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <input name="delivery_address" placeholder="Delivery address" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <input name="delivery_fee" type="number" step="0.01" min="0" placeholder="Delivery fee" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <input name="notes" placeholder="Notes" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Create order</button>
    </form>

    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr><th class="px-3 py-2">Order</th><th class="px-3 py-2">Type</th><th class="px-3 py-2">Table</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Total</th><th class="px-3 py-2">Due</th><th class="px-3 py-2"></th></tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr class="border-t border-slate-100">
                        <td class="px-3 py-2 font-medium">{{ $order->order_number ?: '#'.$order->id }}</td>
                        <td class="px-3 py-2">{{ $order->orderTypeLabel() }}</td>
                        <td class="px-3 py-2">{{ $order->table?->name ?? '-' }}</td>
                        <td class="px-3 py-2">{{ ucfirst($order->status) }}</td>
                        <td class="px-3 py-2">{{ number_format((float) $order->total, 2) }}</td>
                        <td class="px-3 py-2">{{ number_format((float) $order->due_total, 2) }}</td>
                        <td class="px-3 py-2"><a class="text-blue-600 hover:underline" href="{{ route('restaurant.orders.show', $order) }}">Open</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection