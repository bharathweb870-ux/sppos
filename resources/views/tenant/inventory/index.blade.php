@extends('layouts.app')

@section('title', 'Inventory - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Inventory</h1>
            <p class="mt-1 text-sm text-slate-500">Stock at your branches, low stock alerts and stock adjustments.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('inventory.movements') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Stock history</a>
            <a href="{{ route('transfers.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Stock transfers</a>
            <a href="{{ route('warehouses.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Warehouses</a>
            <a href="{{ route('warehouse-transfers.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Warehouse transfers</a>
        </div>
    </div>

    @if ($alerts->isNotEmpty())
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm text-amber-900">
                <span class="font-semibold">Low stock alert:</span> {{ $alerts->count() }} {{ $alerts->count() === 1 ? 'item is' : 'items are' }} at or below the alert level.
            </p>
            @unless ($lowOnly)
                <a href="{{ route('inventory.index', array_filter(['low' => 1, 'branch_id' => $filters['branch_id'], 'q' => $filters['q']])) }}"
                   class="rounded-lg bg-amber-500 px-3 py-1.5 text-sm font-semibold text-white hover:bg-amber-600">Show low stock</a>
            @endunless
        </div>
    @endif

    <form method="GET" action="{{ route('inventory.index') }}" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-5">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search product, SKU or barcode"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none sm:col-span-2">
        <select name="branch_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All branches</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="low" value="1" @checked($lowOnly) class="rounded border-slate-300">
            Low stock only
        </label>
        <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('inventory.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    @if ($lowOnly)
        <section class="mb-6 rounded-2xl border border-amber-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-semibold text-slate-900">Low stock items</h2>
                <p class="mt-1 text-sm text-slate-500">Active products with stock at or below their alert level. Set the alert level on the product page.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">SKU</th>
                            <th class="px-4 py-3">Branch</th>
                            <th class="px-4 py-3 text-right">In stock</th>
                            <th class="px-4 py-3 text-right">Alert level</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($alerts as $alert)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $alert['product']->name }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $alert['product']->sku }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $alert['branch']->name }}</td>
                                <td class="px-4 py-3 text-right font-medium text-red-600">{{ rtrim(rtrim(number_format((float) $alert['quantity'], 3), '0'), '.') }} {{ $alert['product']->unit }}</td>
                                <td class="px-4 py-3 text-right text-slate-700">{{ rtrim(rtrim(number_format((float) $alert['threshold'], 3), '0'), '.') }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($tenantContext->hasPermission('products.edit'))
                                        <a href="{{ route('products.edit', $alert['product']) }}" class="text-sm font-medium text-slate-700 hover:underline">Open</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No low stock items right now.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Branch</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">SKU</th>
                    <th class="px-4 py-3 text-right">In stock</th>
                    <th class="px-4 py-3 text-right">Alert level</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($balances as $balance)
                    @php
                        $threshold = (float) optional($balance->product)->low_stock_threshold;
                        $isLow = $threshold > 0 && bccomp((string) $balance->quantity, (string) optional($balance->product)->low_stock_threshold, 3) <= 0;
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-slate-600">{{ $balance->branch?->name }}</td>
                        <td class="px-4 py-3">
                            @if ($balance->product)
                                <a href="{{ route('products.edit', $balance->product) }}" class="font-medium text-slate-900 hover:underline">{{ $balance->product->name }}</a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $balance->product?->sku }}</td>
                        <td class="px-4 py-3 text-right font-medium text-slate-900">{{ rtrim(rtrim(number_format((float) $balance->quantity, 3), '0'), '.') }} {{ $balance->product?->unit }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $threshold > 0 ? rtrim(rtrim(number_format($threshold, 3), '0'), '.') : '-' }}</td>
                        <td class="px-4 py-3">
                            @if ($isLow)
                                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">Low stock</span>
                            @else
                                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">OK</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No stock records yet. Add stock on a product page, receive a purchase order or make a transfer.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $balances->links() }}</div>

    <section class="mt-8 rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Stock by warehouse</h2>
                <p class="mt-1 text-sm text-slate-500">Warehouse stock is tracked separately from branch stock. Use warehouse transfers to move stock between warehouses.</p>
            </div>
            <form method="GET" class="flex gap-2">
                <input type="hidden" name="q" value="{{ $filters['q'] }}">
                <select name="warehouse_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((string) $filters['warehouse_id'] === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Warehouse</th><th class="px-4 py-3">Location</th><th class="px-4 py-3">Product</th><th class="px-4 py-3 text-right">On hand</th><th class="px-4 py-3 text-right">Reserved</th><th class="px-4 py-3 text-right">Available</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($warehouseStocks as $ws)
                        <tr>
                            <td class="px-4 py-3 text-slate-600">{{ $ws->warehouse?->name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $ws->location?->code ?? '-' }}</td>
                            <td class="px-4 py-3 font-medium text-slate-900">{{ $ws->product?->name }}</td>
                            <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float) $ws->quantity, 3), '0'), '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float) $ws->reserved_quantity, 3), '0'), '.') }}</td>
                            <td class="px-4 py-3 text-right font-medium text-slate-900">{{ rtrim(rtrim(number_format((float) $ws->available_quantity, 3), '0'), '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No warehouse stock records yet. Add stock to a warehouse or create a warehouse transfer.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">{{ $warehouseStocks->links() }}</div>
    </section>

    @if ($canAdjust)
        <section class="mt-6 max-w-4xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Adjust stock</h2>
            <p class="mt-1 text-sm text-slate-500">Add or remove stock with a reason. Every change is saved in the stock history.</p>
            <form method="POST" action="{{ route('inventory.adjust') }}" class="mt-4 grid gap-3 sm:grid-cols-3"
                  data-confirm="Save this stock adjustment?">
                @csrf
                <div>
                    <label for="adjust_branch_id" class="block text-xs font-medium text-slate-600">Branch</label>
                    <select id="adjust_branch_id" name="branch_id" required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        @foreach ($branches->where('is_active', true) as $branch)
                            <option value="{{ $branch->id }}" @selected((int) old('branch_id', $filters['branch_id']) === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="adjust_product_id" class="block text-xs font-medium text-slate-600">Product</label>
                    <select id="adjust_product_id" name="product_id" required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">Select a product</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((int) old('product_id') === $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="adjust_direction" class="block text-xs font-medium text-slate-600">Change</label>
                    <select id="adjust_direction" name="direction"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="add" @selected(old('direction', 'add') === 'add')>Add stock</option>
                        <option value="remove" @selected(old('direction') === 'remove')>Remove stock</option>
                    </select>
                </div>
                <div>
                    <label for="adjust_quantity" class="block text-xs font-medium text-slate-600">Quantity</label>
                    <input id="adjust_quantity" name="quantity" type="number" step="0.001" min="0.001" required value="{{ old('quantity') }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div>
                    <label for="adjust_warehouse_id" class="block text-xs font-medium text-slate-600">Warehouse (optional)</label>
                    <select id="adjust_warehouse_id" name="warehouse_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Branch stock (no warehouse)</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->branch?->name }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="adjust_movement_type" class="block text-xs font-medium text-slate-600">Stock type</label>
                    <select id="adjust_movement_type" name="movement_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="adjustment" @selected(old('movement_type', 'adjustment') === 'adjustment')>Manual adjustment</option>
                        <option value="opening_stock" @selected(old('movement_type') === 'opening_stock')>Opening stock</option>
                        <option value="damaged" @selected(old('movement_type') === 'damaged')>Damaged stock</option>
                        <option value="sale_return" @selected(old('movement_type') === 'sale_return')>Stock return</option>
                    </select>
                </div>
                <div>
                    <label for="adjust_reason" class="block text-xs font-medium text-slate-600">Reason (optional)</label>
                    <input id="adjust_reason" name="reason" type="text" maxlength="255" value="{{ old('reason') }}" placeholder="Damaged, stock count"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="flex items-end sm:col-span-4">
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save adjustment</button>
                </div>
            </form>
        </section>
    @endif
@endsection
