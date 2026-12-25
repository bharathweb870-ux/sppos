@extends(app(\App\Tenancy\TenantContext::class)->isPosInterface() || session('pos_mode', false) ? 'layouts.pos' : 'layouts.app')

@section('title', 'Restaurant')

@section('content')
<div class="space-y-6" x-data="{ tab: 'tables' }">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-slate-900">Restaurant operations</h1>
        <form method="GET" action="{{ route('restaurant.index') }}" class="flex items-center gap-2">
            <select name="branch_id" class="rounded border border-slate-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($branch->id === $branchId)>{{ $branch->name }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @if (session('status'))
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded border border-rose-200 bg-rose-50 px-4 py-2 text-sm text-rose-700">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="flex gap-2 border-b border-slate-200">
        <button type="button" class="px-4 py-2 text-sm font-medium" :class="tab === 'tables' ? 'border-b-2 border-slate-900 text-slate-900' : 'text-slate-500'" @click="tab = 'tables'">Tables</button>
        <button type="button" class="px-4 py-2 text-sm font-medium" :class="tab === 'orders' ? 'border-b-2 border-slate-900 text-slate-900' : 'text-slate-500'" @click="tab = 'orders'">Orders</button>
        <button type="button" class="px-4 py-2 text-sm font-medium" :class="tab === 'setup' ? 'border-b-2 border-slate-900 text-slate-900' : 'text-slate-500'" @click="tab = 'setup'">Setup</button>
    </div>

    <div x-show="tab === 'tables'">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($tables as $table)
                <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-slate-900">{{ $table->name }}</div>
                            <div class="text-xs text-slate-500">{{ $table->section?->name ?? 'No section' }} · {{ $table->capacity }} seats</div>
                        </div>
                        <span class="rounded-full px-2 py-1 text-xs font-medium
                            @if ($table->status === 'free') bg-emerald-100 text-emerald-700
                            @elseif ($table->status === 'occupied') bg-amber-100 text-amber-700
                            @elseif ($table->status === 'reserved') bg-blue-100 text-blue-700
                            @elseif ($table->status === 'cleaning') bg-slate-200 text-slate-700
                            @else bg-rose-100 text-rose-700 @endif">
                            {{ $table->statusLabel() }}
                        </span>
                    </div>
                    <form method="POST" action="{{ route('restaurant.tables.update', $table) }}" class="mt-3 space-y-2">
                        @csrf
                        @method('PUT')
                        <select name="status" class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                            @foreach (App\Models\RestaurantTable::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected($table->status === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button class="w-full rounded bg-slate-900 px-2 py-1 text-xs font-medium text-white">Update</button>
                    </form>
                    <div class="mt-2 flex gap-2">
                        <form method="POST" action="{{ route('restaurant.tables.release', $table) }}" class="flex-1">
                            @csrf
                            <button class="w-full rounded border border-slate-300 px-2 py-1 text-xs">Release</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div x-show="tab === 'orders'" class="space-y-3">
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Order</th>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Table</th>
                        <th class="px-3 py-2">Waiter</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Total</th>
                        <th class="px-3 py-2">Due</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr class="border-t border-slate-100">
                            <td class="px-3 py-2 font-medium">{{ $order->order_number ?: '#'.$order->id }}</td>
                            <td class="px-3 py-2">{{ $order->orderTypeLabel() }}</td>
                            <td class="px-3 py-2">{{ $order->table?->name ?? '-' }}</td>
                            <td class="px-3 py-2">{{ $order->waiter?->name ?? '-' }}</td>
                            <td class="px-3 py-2">{{ ucfirst($order->status) }}</td>
                            <td class="px-3 py-2">{{ number_format((float) $order->total, 2) }}</td>
                            <td class="px-3 py-2">{{ number_format((float) $order->due_total, 2) }}</td>
                            <td class="px-3 py-2">
                                <a class="text-blue-600 hover:underline" href="{{ route('restaurant.orders.show', $order) }}">Open</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div x-show="tab === 'setup'" class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="font-semibold text-slate-900">Add section</h2>
            <form method="POST" action="{{ route('restaurant.sections.store') }}" class="mt-3 space-y-2">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $branchId }}">
                <input name="name" placeholder="Section name" class="w-full rounded border border-slate-300 px-3 py-2 text-sm" required>
                <input name="description" placeholder="Description" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Save section</button>
            </form>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="font-semibold text-slate-900">Add table</h2>
            <form method="POST" action="{{ route('restaurant.tables.store') }}" class="mt-3 space-y-2">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $branchId }}">
                <input name="name" placeholder="Table name" class="w-full rounded border border-slate-300 px-3 py-2 text-sm" required>
                <input name="table_number" placeholder="Table number" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                <input name="capacity" type="number" min="1" value="4" placeholder="Capacity" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                <select name="section_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    <option value="">No section</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}">{{ $section->name }}</option>
                    @endforeach
                </select>
                <input name="description" placeholder="Description" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Save table</button>
            </form>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4 lg:col-span-2">
            <h2 class="font-semibold text-slate-900">Create order</h2>
            <form method="POST" action="{{ route('restaurant.orders.store') }}" class="mt-3 grid gap-3 md:grid-cols-3">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $branchId }}">
                <select name="order_type" class="rounded border border-slate-300 px-3 py-2 text-sm">
                    <option value="dine_in">Dine in</option>
                    <option value="takeaway">Takeaway</option>
                    <option value="delivery">Delivery</option>
                </select>
                <select name="restaurant_table_id" class="rounded border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Table (dine in)</option>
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
                <input name="customer_name" placeholder="Customer name" class="rounded border border-slate-300 px-3 py-2 text-sm">
                <input name="customer_phone" placeholder="Phone" class="rounded border border-slate-300 px-3 py-2 text-sm">
                <input name="delivery_address" placeholder="Delivery address" class="rounded border border-slate-300 px-3 py-2 text-sm">
                <input name="delivery_fee" type="number" step="0.01" min="0" placeholder="Delivery fee" class="rounded border border-slate-300 px-3 py-2 text-sm">
                <input name="notes" placeholder="Notes" class="rounded border border-slate-300 px-3 py-2 text-sm md:col-span-2">
                <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Create order</button>
            </form>
        </div>
    </div>
</div>
@endsection