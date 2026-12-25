@extends('layouts.pos')

@section('title', 'Point of sale - '.$business->name)

@section('content')
    @php
        $template = $posTemplate ?? ['name' => 'General POS', 'layout_key' => 'standard_grid', 'inventory_mode' => 'standard', 'is_fallback' => false];
        $layoutKey = $template['layout_key'] ?? 'standard_grid';
        $inventoryMode = $template['inventory_mode'] ?? 'standard';
        $isRestaurantTemplate = in_array($layoutKey, ['restaurant_grid', 'quick_drinks', 'quick_order', 'production_orders', 'events_orders'], true);
        $showVariantPicker = $inventoryMode === 'variant' || $layoutKey === 'variant_grid';
        $showSerialPicker = $inventoryMode === 'serial' || in_array($layoutKey, ['serial_grid', 'item_serial'], true);
        $productGridClass = match ($layoutKey) {
            'quick_drinks', 'quick_order' => 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6',
            'variant_grid', 'serial_grid', 'service_jobs', 'rental_assets', 'events_orders' => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3',
            'bulk_grid', 'unit_grid' => 'grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-3',
            default => 'grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-6',
        };
        $mainColumnClass = in_array($layoutKey, ['variant_grid', 'serial_grid', 'service_jobs', 'rental_assets', 'events_orders', 'bulk_grid'], true) ? 'lg:col-span-7' : 'lg:col-span-8';
        $cartColumnClass = in_array($layoutKey, ['variant_grid', 'serial_grid', 'service_jobs', 'rental_assets', 'events_orders', 'bulk_grid'], true) ? 'lg:col-span-5' : 'lg:col-span-4';
        $workflowHint = match (true) {
            $layoutKey === 'restaurant_grid' => 'Restaurant workflow: choose order type and table at payment.',
            $layoutKey === 'quick_drinks' => 'Quick drink workflow: fast item entry and customization at payment.',
            $layoutKey === 'quick_order' => 'Quick order workflow: fast counter checkout.',
            $layoutKey === 'production_orders' => 'Production workflow: batch and expiry stock is deducted at checkout.',
            $layoutKey === 'events_orders' => 'Events workflow: add menu packages and an order note.',
            $layoutKey === 'variant_grid' => 'Variant retail workflow: select a size / colour variant for each item.',
            $layoutKey === 'barcode_grid' => 'Barcode retail workflow: scan or search to add items quickly.',
            $layoutKey === 'serial_grid', $layoutKey === 'item_serial' => 'Serial workflow: select an in-stock serial / IMEI for each item.',
            $layoutKey === 'unit_grid' => 'Unit & measurement workflow: enter quantities in the product unit.',
            $layoutKey === 'bulk_grid' => 'Wholesale workflow: bulk quantities and customer accounts.',
            $layoutKey === 'service_jobs' => 'Service workflow: add services and record the job note at payment.',
            $layoutKey === 'rental_assets' => 'Rental workflow: add rental assets and record the rental period note.',
            default => 'General workflow: add products and proceed to payment.',
        };
        $inventoryBadge = match ($inventoryMode) {
            'variant' => 'Variant stock',
            'batch_expiry' => 'Batch & expiry',
            'serial' => 'Serial / IMEI',
            'non_stock' => 'Non-stock service',
            'rental' => 'Rental asset',
            'unit_conversion' => 'Unit conversion',
            default => 'Standard stock',
        };
        $holdNotePlaceholder = match (true) {
            $isRestaurantTemplate => 'Table / order note (optional)',
            $layoutKey === 'bulk_grid' => 'Customer / dispatch note (optional)',
            $layoutKey === 'service_jobs' => 'Job / staff note (optional)',
            $layoutKey === 'rental_assets' => 'Rental period / asset note (optional)',
            default => 'Hold note (optional)',
        };
    @endphp
    <div class="flex flex-col min-h-full pb-24 lg:pb-0">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#E1E7F0] bg-white px-3 py-2.5 text-sm shadow-sm sm:px-4">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-[#0D1B6F] px-3 py-1 text-xs font-semibold text-white">POS template: {{ $template['name'] }}</span>
                <span class="rounded-full bg-[#F3F6FC] px-3 py-1 text-xs font-medium text-[#172033]">{{ $inventoryBadge }}</span>
                @if (! empty($template['is_fallback']))
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800">Default template (safe fallback)</span>
                @endif
            </div>
            <p class="text-xs text-[#667085]">{{ $workflowHint }}</p>
        </div>
        <div class="grid flex-1 grid-cols-12 gap-3">
            <section class="col-span-12 flex min-h-0 flex-col gap-2 {{ $mainColumnClass }} lg:min-h-0">
                <div class="rounded-2xl border border-[#E1E7F0] bg-white p-3 shadow-sm">
                    <form method="POST" action="{{ route('pos.scan') }}" class="flex gap-2">
                        @csrf
                        <div class="relative flex-1">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[#667085]">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 5a2 2 0 012-2h2l2 5-2.5 1.5a11 11 0 005 5L13 12l5 2v2a2 2 0 01-2 2h-1C8.82 18 4 13.18 4 7V6a2 2 0 011-1z"></path></svg>
                            </span>
                            <input id="barcode-input" name="barcode" type="text" autofocus autocomplete="off"
                                   placeholder="Scan barcode or search product..."
                                   class="w-full rounded-xl border border-[#E1E7F0] bg-[#F3F6FC] py-3 pl-10 pr-24 text-[16px] focus:border-[#1769E8] focus:bg-white focus:outline-none">
                            <span class="absolute inset-y-0 right-3 flex items-center text-xs font-semibold text-[#667085]">F2</span>
                        </div>
                        <button type="submit" class="whitespace-nowrap rounded-xl bg-[#1769E8] px-5 py-3 text-[15px] font-semibold text-white hover:bg-blue-700">Add</button>
                    </form>

                    <form method="GET" action="{{ route('pos.index') }}" class="pos-search-form mt-3 flex flex-col gap-2 sm:flex-row">
                        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search products"
                               class="min-w-0 w-full flex-1 rounded-xl border border-[#E1E7F0] bg-white px-4 py-2.5 text-[15px] focus:border-[#1769E8] focus:outline-none">
                        <select name="category_id" class="w-full rounded-xl border border-[#E1E7F0] bg-white px-3 py-2.5 text-[15px] focus:border-[#1769E8] focus:outline-none sm:w-auto">
                            <option value="">All categories</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-xl border border-[#E1E7F0] bg-white px-4 py-2.5 text-[15px] font-medium text-[#172033] hover:bg-slate-50">Find</button>
                    </form>

                    <div id="pos-category-pills" class="mt-3 flex gap-2 overflow-x-auto pb-1">
                        <a href="{{ route('pos.index', ['q' => $filters['q']]) }}"
                           class="whitespace-nowrap rounded-full px-4 py-1.5 text-sm font-medium transition {{ $filters['category_id'] === '' || $filters['category_id'] === null ? 'bg-[#1769E8] text-white' : 'border border-[#E1E7F0] bg-white text-[#172033] hover:bg-slate-50' }}">
                            All
                        </a>
                        @foreach ($categories as $category)
                            <a href="{{ route('pos.index', ['q' => $filters['q'], 'category_id' => $category->id]) }}"
                               class="whitespace-nowrap rounded-full px-4 py-1.5 text-sm font-medium transition {{ (string) $filters['category_id'] === (string) $category->id ? 'bg-[#1769E8] text-white' : 'border border-[#E1E7F0] bg-white text-[#172033] hover:bg-slate-50' }}">
                                {{ $category->name }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <div id="pos-product-grid" class="rounded-2xl border border-[#E1E7F0] bg-white p-2 shadow-sm sm:p-3">
                    <div class="grid gap-2 {{ $productGridClass }}">
                        @forelse ($products as $product)
                            @php
                                $stock = $product->variants->isNotEmpty() ? $product->variants->sum('stock_quantity') : (float) ($stockByProduct[$product->id] ?? 0);
                                $canAdd = ! (bool) $product->track_stock || $stock > 0;
                            @endphp
                            <div class="flex min-w-0 flex-col rounded-lg border border-[#E1E7F0] bg-white p-2 shadow-sm">
                                <div class="flex {{ in_array($layoutKey, ['quick_order', 'quick_drinks', 'barcode_grid'], true) ? 'h-14' : 'h-20' }} w-full items-center justify-center overflow-hidden rounded-lg bg-[#F3F6FC] text-base font-bold text-[#667085]">
                                    @if ($product->image_path)
                                        <img src="{{ route('products.image', $product) }}?v={{ md5($product->image_path) }}" alt="{{ $product->name }}" class="h-full w-full object-cover" onerror="this.style.display='none'">
                                    @else
                                        {{ strtoupper(substr($product->name, 0, 2)) }}
                                    @endif
                                </div>
                                <div class="mt-1.5 min-w-0">
                                    <p class="line-clamp-2 break-words text-sm font-semibold text-[#172033]" title="{{ $product->name }}">{{ $product->name }}</p>
                                    <p class="mt-0.5 break-words text-sm font-bold text-[#1769E8] sm:text-[15px]">{{ number_format((float) $product->selling_price, 2) }} {{ $business->currency }}</p>
                                </div>
                                <form method="POST" action="{{ route('pos.cart.add') }}" class="pos-add-form mt-2 flex flex-col gap-1.5">
                                    <input type="hidden" name="order_type" value="" data-order-type-input>
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                                    <input type="hidden" name="quantity" value="1">
                                    @if ($showVariantPicker && $product->variants->isNotEmpty())
                                        <select name="variant_id" required class="w-full min-w-0 rounded-md border border-[#E1E7F0] px-2 py-1.5 text-xs focus:border-[#1769E8] focus:outline-none">
                                            <option value="" disabled selected>Variant (required)</option>
                                            @foreach ($product->variants as $variant)
                                                <option value="{{ $variant->id }}">{{ $variant->size }}/{{ $variant->color }} ({{ rtrim(rtrim(number_format((float)$variant->stock_quantity,3),'0'),'.') }})</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    @php $inStockSerials = $product->serials; @endphp
                                    @if ($showSerialPicker && $inStockSerials->isNotEmpty())
                                        <select name="serial_ids[]" required class="w-full min-w-0 rounded-md border border-[#E1E7F0] px-2 py-1.5 text-xs focus:border-[#1769E8] focus:outline-none">
                                            <option value="" disabled selected>Serial (required)</option>
                                            @foreach ($inStockSerials as $serial)
                                                <option value="{{ $serial->id }}">{{ $serial->serial_number }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    @if ($product->modifierGroups->isNotEmpty())
                                        <select name="modifiers[]" multiple class="w-full min-w-0 rounded-md border border-[#E1E7F0] px-2 py-1 text-xs focus:border-[#1769E8] focus:outline-none" size="3">
                                            @foreach ($product->modifierGroups as $group)
                                                <optgroup label="{{ $group->name }}">
                                                    @foreach ($group->options as $option)
                                                        @if ($option->is_active)
                                                            <option value="{{ $option->id }}">{{ $option->name }} (+{{ number_format((float) $option->price_adjustment, 2) }})</option>
                                                        @endif
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                    @endif
                                    <button type="submit" @disabled(! $canAdd)
                                            class="min-h-[44px] w-full rounded-md bg-[#1769E8] px-2 py-1.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300">
                                        Add
                                    </button>
                                </form>
                            </div>
                        @empty
                            <div class="col-span-full rounded-xl border border-dashed border-[#E1E7F0] p-8 text-center text-sm text-[#667085]">
                                No active products match your search.
                            </div>
                        @endforelse
                    </div>
                </div>
            </section>

            <aside id="pos-cart" class="col-span-12 flex flex-col rounded-2xl border border-[#E1E7F0] bg-white shadow-sm {{ $cartColumnClass }} lg:sticky lg:top-2 lg:max-h-[calc(100vh-1rem)] lg:overflow-hidden">
                <div class="shrink-0 border-b border-[#E1E7F0] p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-[18px] font-bold text-[#172033]">Cart ({{ count($cart['lines']) }})</h2>
                        <div class="flex items-center gap-2">
                            @if ($cart['lines'] !== [])
                                <form method="POST" action="{{ route('pos.cart.clear') }}" data-confirm="Clear all items from the cart?">
                                    @csrf
                                    <button type="submit" class="min-h-[44px] px-1 text-sm font-medium text-[#667085] hover:text-[#DC2626]">Clear</button>
                                </form>
                            @endif
                            <button type="button" id="pos-cart-close" class="inline-flex min-h-[44px] items-center rounded-lg border border-[#E1E7F0] px-3 text-sm font-medium text-[#172033] lg:hidden">Close</button>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('pos.customer') }}" class="pos-customer-form mt-3 flex gap-2">
                        @csrf
                        <select name="customer_id" class="w-full min-w-0 flex-1 rounded-xl border border-[#E1E7F0] bg-white px-3 py-2 text-sm focus:border-[#1769E8] focus:outline-none">
                            <option value="">Walk-in customer</option>
                            @foreach ($customers as $option)
                                <option value="{{ $option->id }}" @selected($customer && $customer->id === $option->id)>{{ $option->name }}{{ $option->mobile ? ' ('.$option->mobile.')' : '' }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-xl border border-[#E1E7F0] bg-white px-3 py-2 text-sm font-medium text-[#172033] hover:bg-slate-50">Set</button>
                    </form>
                    <p class="mt-2 text-xs text-[#667085]">
                        Current: <span class="font-medium text-[#172033]">{{ $customer?->name ?? 'Walk-in customer' }}</span>
                        @if ($tenantContext->hasPermission('customers.create'))
                            <button type="button" onclick="document.getElementById('quick-customer').classList.toggle('hidden')" class="ml-2 text-[#1769E8] hover:underline">Quick add</button>
                        @endif
                    </p>

                    @if ($tenantContext->hasPermission('customers.create'))
                        <div id="quick-customer" class="mt-2 hidden rounded-xl border border-[#E1E7F0] bg-[#F3F6FC] p-3">
                            <form method="POST" action="{{ route('customers.store') }}" class="grid gap-2">
                                @csrf
                                <input type="hidden" name="select_for_pos" value="1">
                                <input name="name" type="text" required placeholder="Name" maxlength="120" class="rounded-lg border border-[#E1E7F0] px-3 py-2 text-sm focus:border-[#1769E8] focus:outline-none">
                                <input name="mobile" type="text" placeholder="Mobile (optional)" maxlength="30" class="rounded-lg border border-[#E1E7F0] px-3 py-2 text-sm focus:border-[#1769E8] focus:outline-none">
                                <button type="submit" class="rounded-lg bg-[#172033] px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">Add and select</button>
                            </form>
                        </div>
                    @endif
                </div>

                <div class="min-h-[120px] flex-1 overflow-y-auto p-4 lg:min-h-0 lg:flex-1 lg:overflow-auto">
                    @if ($cart['lines'] === [])
                        <p class="text-sm text-[#667085]">The cart is empty. Scan a barcode or add a product.</p>
                    @else
                        <div class="space-y-2">
                            @foreach ($cart['lines'] as $line)
                                <div class="rounded-xl border border-[#E1E7F0] p-2">
                                    <form method="POST" action="{{ route('pos.cart.update') }}" class="pos-update-form flex flex-nowrap items-center gap-2">
                                        @csrf
                                        <input type="hidden" name="line_key" value="{{ $line['line_key'] }}">
                                        <input type="hidden" name="product_id" value="{{ $line['product_id'] }}">
                                        <input type="hidden" name="variant_id" value="{{ $line['variant_id'] }}">
                                        <div class="flex min-w-0 flex-1 items-center gap-2">
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#F3F6FC] text-xs font-bold text-[#667085]">
                                                {{ strtoupper(substr($line['name'], 0, 2)) }}
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-semibold text-[#172033]">
                                                    {{ $line['name'] }}
                                                    @unless ($line['is_active'])
                                                        <span class="ml-1 rounded bg-amber-100 px-1 py-0.5 text-[9px] font-medium text-amber-800">Inactive</span>
                                                    @endunless
                                                </p>
                                                <p class="truncate text-[11px] text-[#667085]">{{ number_format($line['price'], 2) }} {{ $business->currency }} / {{ $line['unit'] }}</p>
                                            </div>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-1">
                                            <button type="button" data-qty-step="-1" aria-label="Decrease quantity"
                                                    class="h-8 w-8 shrink-0 rounded-lg border border-[#E1E7F0] bg-white text-sm font-semibold text-[#172033] hover:bg-slate-100">&minus;</button>
                                            <input name="quantity" type="number" step="0.001" min="0" value="{{ rtrim(rtrim(number_format($line['quantity'], 3, '.', ''), '0'), '.') }}"
                                                   class="h-8 w-12 rounded-lg border border-[#E1E7F0] bg-white px-1 text-center text-sm focus:border-[#1769E8] focus:outline-none">
                                            <button type="button" data-qty-step="1" aria-label="Increase quantity"
                                                    class="h-8 w-8 shrink-0 rounded-lg border border-[#E1E7F0] bg-white text-sm font-semibold text-[#172033] hover:bg-slate-100">+</button>
                                        </div>
                                        @if ($tenantContext->hasPermission('sales.discount'))
                                            <input name="discount" type="number" step="0.01" min="0" value="{{ number_format($line['discount'], 2, '.', '') }}"
                                                   class="h-8 w-16 shrink-0 rounded-lg border border-[#E1E7F0] bg-white px-1 text-center text-xs focus:border-[#1769E8] focus:outline-none" title="Discount">
                                        @endif
                                        <div class="shrink-0 text-right">
                                            <p class="text-sm font-bold text-[#172033]">{{ number_format($line['line_total'], 2) }}</p>
                                        </div>
                                        <button type="button" class="pos-remove-trigger shrink-0 text-[#DC2626] hover:text-red-700" aria-label="Remove"
                                                data-remove-line="{{ $line['line_key'] }}" data-remove-product="{{ $line['product_id'] }}" data-remove-variant="{{ $line['variant_id'] }}">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('pos.cart.remove') }}" class="pos-remove-form hidden">
                                        @csrf
                                        <input type="hidden" name="line_key" value="{{ $line['line_key'] }}">
                                        <input type="hidden" name="product_id" value="{{ $line['product_id'] }}">
                                        <input type="hidden" name="variant_id" value="{{ $line['variant_id'] }}">
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="shrink-0 border-t border-[#E1E7F0] p-4">
                    @if ($isRestaurantTemplate)
                        @php
                            $orderTypeChosen = session()->has('pos_order_type') && in_array(session('pos_order_type'), ['dine_in', 'takeaway', 'delivery'], true);
                            $currentOrderType = session('pos_order_type', 'dine_in');
                            $currentTableId = session('pos_restaurant_table_id');
                            $currentTable = collect($restaurantTables)->firstWhere('id', (int) $currentTableId);
                            $orderTypeLabels = ['dine_in' => 'Dine-in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'];
                        @endphp
                        @if (count($cart['lines']) > 0 && $orderTypeChosen)
                            <div class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-[#E1E7F0] bg-[#F3F6FC] px-3 py-2 text-sm">
                                <span class="font-medium text-[#172033]">
                                    {{ $orderTypeLabels[$currentOrderType] ?? 'Dine-in' }}
                                    @if ($currentOrderType === 'dine_in' && $currentTable)
                                        &middot; {{ $currentTable->name }}
                                    @endif
                                </span>
                                <button type="button" data-open-order-type class="min-h-[36px] text-xs font-semibold text-[#1769E8] hover:underline">Change</button>
                            </div>
                        @endif                    @endif
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between text-[#667085]"><dt>Subtotal</dt><dd>{{ number_format($cart['subtotal'], 2) }}</dd></div>
                        <div class="flex justify-between text-[#667085]"><dt>Discount</dt><dd>-{{ number_format($cart['discount_total'], 2) }}</dd></div>
                        <div class="flex justify-between text-[#667085]"><dt>Tax</dt><dd>{{ number_format($cart['tax_total'], 2) }}</dd></div>
                        <div class="flex justify-between border-t border-[#E1E7F0] pt-2 text-[28px] font-bold text-[#172033]"><dt>Total</dt><dd>{{ number_format($cart['total'], 2) }} {{ $business->currency }}</dd></div>
                    </dl>

                    @if ($tenantContext->hasPermission('sales.hold'))
                        <form method="POST" action="{{ route('pos.hold') }}" class="pos-hold-form mt-4 flex gap-2">
                            @csrf
                            <input name="note" type="text" placeholder="{{ $holdNotePlaceholder }}" maxlength="255" class="min-w-0 flex-1 rounded-xl border border-[#E1E7F0] bg-white px-3 py-2 text-sm focus:border-[#1769E8] focus:outline-none">
                            <button type="submit" class="shrink-0 rounded-xl border border-[#E1E7F0] bg-white px-4 py-3 text-[15px] font-semibold text-[#172033] hover:bg-slate-50">Hold order</button>
                        </form>
                    @endif

                    @if ($isRestaurantTemplate)
                        <form method="POST" action="{{ route('pos.send-kitchen') }}" class="pos-send-kitchen-form mt-3">
                            @csrf
                            <button type="submit" class="block w-full rounded-xl border border-[#E1E7F0] bg-white px-4 py-3 text-center text-[15px] font-bold text-[#172033] hover:bg-slate-50">
                                Send to Kitchen / Create KOT
                            </button>
                        </form>
                        @php($kotId = session('pos_pending_kitchen_order_id') ?: session('pos_last_kitchen_order_id'))
                        <a id="pos-print-kot" href="{{ $kotId ? route('restaurant.orders.kot', $kotId) : '#' }}" target="_blank" rel="noopener"
                           class="mt-3 block w-full rounded-xl border border-[#E1E7F0] bg-white px-4 py-3 text-center text-[15px] font-bold text-[#172033] hover:bg-slate-50 {{ $kotId ? '' : 'hidden' }}">
                            Print KOT
                        </a>
                    @elseif (session('pos_last_kitchen_order_id'))
                        <a href="{{ route('restaurant.orders.kot', session('pos_last_kitchen_order_id')) }}" target="_blank"
                           class="mt-3 block w-full rounded-xl border border-[#E1E7F0] bg-white px-4 py-3 text-center text-[15px] font-bold text-[#172033] hover:bg-slate-50">
                            Print KOT
                        </a>
                    @endif
                    <a href="{{ route('pos.payment') }}" class="mt-3 block w-full rounded-xl bg-[#16A34A] px-4 py-3 text-center text-[15px] font-bold text-white hover:bg-green-700">
                        Proceed to payment
                    </a>
                </div>
            </aside>
        </div>

        <div id="pos-cart-backdrop" class="fixed inset-0 z-[65] hidden bg-slate-900/50 lg:hidden"></div>

        {{-- Mobile cart bar: always reachable on small screens --}}
        <div class="fixed inset-x-0 bottom-0 z-40 flex items-center gap-2 border-t border-[#E1E7F0] bg-white px-3 py-2 shadow-[0_-4px_16px_rgba(15,23,42,0.10)] lg:hidden">
            <button type="button" id="pos-cart-open" class="flex min-h-[48px] min-w-0 flex-1 items-center justify-between gap-2 rounded-xl border border-[#E1E7F0] bg-[#F3F6FC] px-3 text-left">
                <span class="shrink-0 text-sm font-semibold text-[#172033]">Cart ({{ count($cart['lines']) }})</span>
                <span class="truncate text-base font-bold text-[#1769E8]">{{ number_format($cart['total'], 2) }} {{ $business->currency }}</span>
            </button>
            <a href="{{ route('pos.payment') }}" class="flex min-h-[48px] shrink-0 items-center justify-center rounded-xl bg-[#16A34A] px-4 text-sm font-bold text-white hover:bg-green-700">Pay</a>
        </div>
    </div>

    @if ($isRestaurantTemplate)
        <div id="pos-order-type-modal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="pos-order-type-title">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl">
                <h3 id="pos-order-type-title" class="text-base font-semibold text-[#172033]">How will this order be served?</h3>
                <p class="mt-1 text-sm text-[#667085]">Choose an order type to start the order.</p>
                <div class="mt-4 grid gap-2">
                    <button type="button" data-order-type="dine_in" class="flex min-h-[52px] items-center justify-center gap-2 rounded-xl bg-[#1769E8] px-4 text-sm font-semibold text-white hover:bg-blue-700">
                        <span aria-hidden="true">&#127869;</span> Dine-in
                    </button>
                    <button type="button" data-order-type="takeaway" class="flex min-h-[52px] items-center justify-center gap-2 rounded-xl border border-[#E1E7F0] bg-white px-4 text-sm font-semibold text-[#172033] hover:bg-slate-50">
                        <span aria-hidden="true">&#128717;</span> Takeaway
                    </button>
                    <button type="button" data-order-type="delivery" class="flex min-h-[52px] items-center justify-center gap-2 rounded-xl border border-[#E1E7F0] bg-white px-4 text-sm font-semibold text-[#172033] hover:bg-slate-50">
                        <span aria-hidden="true">&#128666;</span> Delivery
                    </button>
                </div>
                <button type="button" data-close-modal class="mt-3 min-h-[44px] w-full text-sm text-[#667085] hover:underline">Cancel</button>
            </div>
        </div>

        <div id="pos-table-modal" class="fixed inset-0 z-[85] hidden items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="pos-table-title">
            <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-xl">
                <div class="flex items-center justify-between">
                    <h3 id="pos-table-title" class="text-base font-semibold text-[#172033]">Select a table</h3>
                    <button type="button" data-close-modal class="text-sm text-[#667085] hover:underline">Cancel</button>
                </div>
                <p class="mt-1 text-sm text-[#667085]">Dine-in orders need a table.</p>
                <div class="mt-4 grid max-h-[60vh] grid-cols-2 gap-2 overflow-y-auto sm:grid-cols-3">
                    @forelse ($restaurantTables as $table)
                        <button type="button" data-table-id="{{ $table->id }}" data-table-name="{{ $table->name }}"
                                class="min-h-[52px] rounded-xl border border-[#E1E7F0] bg-white px-2 py-2 text-sm font-semibold text-[#172033] hover:border-[#1769E8] hover:bg-blue-50">
                            {{ $table->name }}
                        </button>
                    @empty
                        <p class="col-span-full rounded-xl border border-dashed border-[#E1E7F0] p-4 text-center text-sm text-[#667085]">No tables are set up for this branch.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div id="pos-delivery-modal" class="fixed inset-0 z-[85] hidden items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="pos-delivery-title">
            <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-xl">
                <div class="flex items-center justify-between">
                    <h3 id="pos-delivery-title" class="text-base font-semibold text-[#172033]">Delivery details</h3>
                    <button type="button" data-close-modal class="text-sm text-[#667085] hover:underline">Cancel</button>
                </div>
                <div class="mt-4 grid gap-2">
                    <input id="pos-delivery-phone" type="text" maxlength="30" placeholder="Phone number" class="rounded-xl border border-[#E1E7F0] px-3 py-2.5 text-sm focus:border-[#1769E8] focus:outline-none">
                    <input id="pos-delivery-address" type="text" maxlength="500" placeholder="Delivery address" class="rounded-xl border border-[#E1E7F0] px-3 py-2.5 text-sm focus:border-[#1769E8] focus:outline-none">
                    <input id="pos-delivery-charge" type="number" step="0.01" min="0" placeholder="Delivery charge (optional)" class="rounded-xl border border-[#E1E7F0] px-3 py-2.5 text-sm focus:border-[#1769E8] focus:outline-none">
                </div>
                <button type="button" id="pos-delivery-confirm" class="mt-4 min-h-[48px] w-full rounded-xl bg-[#1769E8] px-4 text-sm font-semibold text-white hover:bg-blue-700">Continue</button>
            </div>
        </div>
    @endif

    @push('scripts')
    <script>
        (function () {
            const barcode = document.getElementById('barcode-input');
            if (barcode && window.matchMedia('(min-width: 1024px)').matches) barcode.focus();

            const quickCustomer = document.getElementById('quick-customer');

            // Mobile cart bottom sheet
            const cart = document.getElementById('pos-cart');
            const cartBackdrop = document.getElementById('pos-cart-backdrop');

            function openCart() {
                if (!cart) return;
                if (window.innerWidth >= 1024) return;
                cart.classList.add('is-open');
                if (cartBackdrop) cartBackdrop.classList.remove('hidden');
                document.body.classList.add('pos-cart-open');
            }

            function closeCart() {
                if (!cart) return;
                cart.classList.remove('is-open');
                if (cartBackdrop) cartBackdrop.classList.add('hidden');
                document.body.classList.remove('pos-cart-open');
            }

            document.getElementById('pos-cart-open')?.addEventListener('click', openCart);
            document.getElementById('pos-cart-close')?.addEventListener('click', closeCart);
            cartBackdrop?.addEventListener('click', closeCart);
            window.matchMedia('(min-width: 1024px)').addEventListener('change', function (e) {
                if (e.matches) closeCart();
            });


            // Auto-submit cart update form on manual quantity/discount change
            document.querySelectorAll('.pos-update-form').forEach(function (form) {
                form.querySelectorAll('input[name="quantity"], input[name="discount"]').forEach(function (input) {
                    input.addEventListener('change', function () {
                        submitCartForm(form);
                    });
                });
            });

            // AJAX cart helpers: update DOM without full page reload
            function csrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || document.querySelector('input[name="_token"]')?.value || '';
            }

            async function refreshCart() {
                try {
                    const res = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    const html = await res.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const newCart = doc.getElementById('pos-cart');
                    const oldCart = document.getElementById('pos-cart');
                    if (newCart && oldCart) {
                        const scroller = oldCart.querySelector('.overflow-y-auto');
                        const scrollTop = scroller ? scroller.scrollTop : 0;
                        oldCart.replaceWith(newCart);
                        const newScroller = newCart.querySelector('.overflow-y-auto');
                        if (newScroller) newScroller.scrollTop = scrollTop;
                    }
                    // Update mobile cart bar total if present
                    const newMobile = doc.querySelector('.fixed.inset-x-0.bottom-0');
                    const oldMobile = document.querySelector('.fixed.inset-x-0.bottom-0');
                    if (newMobile && oldMobile) oldMobile.replaceWith(newMobile);
                } catch (e) { /* fallback: reload */ window.location.reload(); }
            }

            async function submitCartForm(form) {
                const btn = form.querySelector('button[type="submit"]');
                if (btn) btn.disabled = true;
                try {
                    const fd = new FormData(form);
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: fd,
                    });
                    if (!res.ok) throw new Error('request failed');
                    await refreshCart();
                    rebindCartHandlers();
                } catch (e) { window.location.reload(); }
                finally { if (btn) btn.disabled = false; }
            }

            function rebindCartHandlers() {
                // Re-bind qty step buttons (already delegated via document, ok)
                document.querySelectorAll('.pos-update-form').forEach(function (form) {
                    form.querySelectorAll('input[name="quantity"], input[name="discount"]').forEach(function (input) {
                        input.addEventListener('change', function () { submitCartForm(form); });
                    });
                });
                document.querySelectorAll('.pos-remove-form').forEach(function (form) {
                    form.addEventListener('submit', function (e) { e.preventDefault(); submitCartForm(form); });
                });
            }

            // Convert remove forms to AJAX
            document.querySelectorAll('form[action*="cart/remove"]').forEach(function (form) {
                form.classList.add('pos-remove-form');
                form.addEventListener('submit', function (e) { e.preventDefault(); submitCartForm(form); });
            });

            // Wire remove trigger buttons to their hidden remove forms
            document.addEventListener('click', function (event) {
                const btn = event.target.closest('.pos-remove-trigger');
                if (!btn) return;
                const card = btn.closest('.rounded-xl');
                const form = card ? card.querySelector('.pos-remove-form') : null;
                if (form) { event.preventDefault(); submitCartForm(form); }
            });

            // Convert add-to-cart forms to AJAX (restaurant popup handles via button click)
            document.querySelectorAll('.pos-add-form').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    if (e.defaultPrevented) return;
                    e.preventDefault();
                    submitCartForm(form);
                });
            });

            // Convert customer selection form to AJAX
            document.querySelectorAll('.pos-customer-form').forEach(function (form) {
                form.addEventListener('submit', function (e) { e.preventDefault(); submitCartForm(form); });
                const sel = form.querySelector('select[name="customer_id"]');
                if (sel) sel.addEventListener('change', function () { submitCartForm(form); });
            });

            // Convert hold form to AJAX
            document.querySelectorAll('.pos-hold-form').forEach(function (form) {
                form.addEventListener('submit', function (e) { e.preventDefault(); submitCartForm(form); });
            });

            // Send to Kitchen / Create KOT (AJAX, delegated so it survives cart refresh)
            function showPosMessage(message, isError) {
                let box = document.getElementById('pos-message');
                if (!box) {
                    box = document.createElement('div');
                    box.id = 'pos-message';
                    box.setAttribute('role', 'status');
                    box.className = 'fixed left-1/2 top-4 z-[120] -translate-x-1/2 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-lg';
                    document.body.appendChild(box);
                }
                box.textContent = message;
                box.className = 'fixed left-1/2 top-4 z-[120] -translate-x-1/2 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-lg ' + (isError ? 'bg-red-600 text-white' : 'bg-green-600 text-white');
                box.classList.remove('hidden');
                clearTimeout(window.__posMsgTimer);
                window.__posMsgTimer = setTimeout(function () { box.classList.add('hidden'); }, 3500);
            }

            function showPrintKot(kotUrl) {
                let link = document.getElementById('pos-print-kot');
                if (!link) {
                    const anchor = document.createElement('a');
                    anchor.id = 'pos-print-kot';
                    anchor.target = '_blank';
                    anchor.rel = 'noopener';
                    anchor.textContent = 'Print KOT';
                    anchor.className = 'mt-3 block w-full rounded-xl border border-[#E1E7F0] bg-white px-4 py-3 text-center text-[15px] font-bold text-[#172033] hover:bg-slate-50';
                    const pay = document.querySelector('a[href$="/pos/payment"]');
                    if (pay && pay.parentNode) pay.parentNode.insertBefore(anchor, pay);
                    else document.getElementById('pos-cart')?.appendChild(anchor);
                    link = anchor;
                }
                link.href = kotUrl;
                link.classList.remove('hidden');
            }

            document.addEventListener('submit', function (e) {
                const form = e.target.closest('.pos-send-kitchen-form');
                if (!form) return;
                e.preventDefault();
                if (form.dataset.submitting === '1') return;
                form.dataset.submitting = '1';
                const btn = form.querySelector('button[type="submit"]');
                const original = btn ? btn.textContent : '';
                if (btn) { btn.disabled = true; btn.textContent = 'Sending to kitchen...'; }
                fetch(form.action, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body: new FormData(form),
                }).then(function (res) {
                    return res.json().catch(function () { return { ok: false, message: 'Unable to create KOT. Please try again.' }; });
                }).then(function (data) {
                    if (data && data.ok && data.kot_url) {
                        showPrintKot(data.kot_url);
                        showPosMessage(data.message || 'Kitchen order sent successfully.', false);
                        refreshCart();
                    } else {
                        showPosMessage((data && data.message) ? data.message : 'Unable to create KOT. Please try again.', true);
                    }
                }).catch(function () {
                    showPosMessage('Unable to create KOT. Please try again.', true);
                }).finally(function () {
                    form.dataset.submitting = '';
                    if (btn) { btn.disabled = false; btn.textContent = original; }
                });
            });

            // Order type and table are chosen in the popup when the first product is added.


            // AJAX product search + category filter
            async function reloadGrid(url) {
                try {
                    const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    const html = await res.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const newGrid = doc.getElementById('pos-product-grid');
                    const newPills = doc.getElementById('pos-category-pills');
                    const oldGrid = document.getElementById('pos-product-grid');
                    const oldPills = document.getElementById('pos-category-pills');
                    if (newGrid && oldGrid) oldGrid.replaceWith(newGrid);
                    if (newPills && oldPills) oldPills.replaceWith(newPills);
                    rebindProductHandlers();
                } catch (e) { window.location.href = url; }
            }
            function rebindProductHandlers() {
                document.querySelectorAll('#pos-category-pills a').forEach(function (a) {
                    a.addEventListener('click', function (e) { e.preventDefault(); reloadGrid(a.href); });
                });
            }
            rebindProductHandlers();
            document.querySelectorAll('.pos-search-form').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    const fd = new FormData(form);
                    const params = new URLSearchParams(fd);
                    const url = form.action + '?' + params.toString();
                    reloadGrid(url);
                    history.replaceState(null, '', url);
                });
            });

            // Convert qty +/- to AJAX (update form)
            document.addEventListener('click', function (event) {
                const btn = event.target.closest('[data-qty-step]');
                if (!btn) return;
                const form = btn.closest('form');
                if (!form || !form.classList.contains('pos-update-form')) return;
                const input = form.querySelector('input[name="quantity"]');
                if (!input) return;
                const step = parseFloat(btn.getAttribute('data-qty-step')) || 0;
                const current = parseFloat(input.value) || 0;
                input.value = Math.max(0, current + step);
                submitCartForm(form);
            });

            document.addEventListener('keydown', function (event) {
                const target = event.target;
                const tag = target && target.tagName ? target.tagName.toLowerCase() : '';
                const typing = tag === 'input' || tag === 'textarea' || tag === 'select';

                if (event.key === 'F2') {
                    event.preventDefault();
                    if (barcode) barcode.focus();
                    return;
                }

                if (event.key === 'F3') {
                    event.preventDefault();
                    const customerSelect = document.querySelector('select[name="customer_id"]');
                    if (customerSelect) customerSelect.focus();
                    return;
                }

                if (event.key === 'F4') {
                    event.preventDefault();
                    const holdButton = document.querySelector('form[action="{{ route('pos.hold') }}"] button[type="submit"]');
                    if (holdButton) holdButton.click();
                    return;
                }

                if (event.key === 'F8') {
                    event.preventDefault();
                    window.location.href = '{{ route('pos.payment') }}';
                    return;
                }

                if (event.key === 'Escape') {
                    if (quickCustomer && !quickCustomer.classList.contains('hidden')) {
                        quickCustomer.classList.add('hidden');
                    }
                    closeCart();
                    return;
                }
            });

            // Restaurant order flow: ask order type when the first product is added,
            // ask a table only for Dine-in, then remember the choice for the whole order.
            @if ($isRestaurantTemplate)
            (function () {
                const state = {
                    chosenType: @json($orderTypeChosen ? $currentOrderType : ''),
                    tableId: @json($currentTableId),
                    tableName: @json($currentTable ? $currentTable->name : ''),
                    phone: @json(session('pos_delivery_phone')),
                    address: @json(session('pos_delivery_address')),
                    charge: @json(session('pos_delivery_charge', 0)),
                };

                const typeModal = document.getElementById('pos-order-type-modal');
                const tableModal = document.getElementById('pos-table-modal');
                const deliveryModal = document.getElementById('pos-delivery-modal');
                let pendingForm = null;

                function hideModal(modal) {
                    if (!modal) return;
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }
                function showModal(modal) {
                    if (!modal) return;
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                }
                function closeAll() {
                    hideModal(typeModal);
                    hideModal(tableModal);
                    hideModal(deliveryModal);
                }
                function cartIsEmpty() {
                    const h2 = document.querySelector('#pos-cart h2');
                    return !!h2 && /Cart \(0\)/.test((h2.textContent || '').trim());
                }

                async function applyOrderDetails() {
                    try {
                        const fd = new FormData();
                        fd.append('_token', csrfToken());
                        fd.append('order_type', state.chosenType || 'dine_in');
                        fd.append('restaurant_table_id', state.tableId || '');
                        fd.append('delivery_phone', state.phone || '');
                        fd.append('delivery_address', state.address || '');
                        fd.append('delivery_charge', state.charge || 0);
                        await fetch('{{ route('pos.order-details') }}', {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                            body: fd,
                        });
                    } catch (e) { /* server validates again on KOT/checkout */ }
                }

                async function submitPending() {
                    const form = pendingForm;
                    pendingForm = null;
                    if (!form) return;
                    const typeInput = form.querySelector('[data-order-type-input]');
                    if (typeInput) typeInput.value = state.chosenType;
                    let tableInput = form.querySelector('[data-table-id-input]');
                    if (!tableInput) {
                        tableInput = document.createElement('input');
                        tableInput.type = 'hidden';
                        tableInput.name = 'restaurant_table_id';
                        tableInput.setAttribute('data-table-id-input', '');
                        form.appendChild(tableInput);
                    }
                    tableInput.value = state.tableId || '';
                    await applyOrderDetails();
                    await submitCartForm(form);
                    rebindCartHandlers();
                }

                document.addEventListener('click', function (e) {
                    const addBtn = e.target.closest('.pos-add-form button[type="submit"]');
                    if (addBtn) {
                        const form = addBtn.closest('form');
                        if (!form) return;
                        if (state.chosenType !== '' || !cartIsEmpty()) {
                            // Order already has a type (or cart has items): add directly.
                            const typeInput = form.querySelector('[data-order-type-input]');
                            if (typeInput && state.chosenType !== '') typeInput.value = state.chosenType;
                            return;
                        }
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        pendingForm = form;
                        showModal(typeModal);
                        return;
                    }
                    const openBtn = e.target.closest('[data-open-order-type]');
                    if (openBtn) {
                        pendingForm = null;
                        showModal(typeModal);
                        return;
                    }
                    if (e.target.closest('[data-close-modal]')) {
                        // Cancel keeps the cart intact and adds nothing.
                        pendingForm = null;
                        closeAll();
                    }
                }, true);

                typeModal?.addEventListener('click', function (e) {
                    const btn = e.target.closest('[data-order-type]');
                    if (!btn) return;
                    state.chosenType = btn.getAttribute('data-order-type') || 'dine_in';
                    hideModal(typeModal);
                    if (state.chosenType === 'dine_in') {
                        showModal(tableModal);
                    } else if (state.chosenType === 'delivery') {
                        showModal(deliveryModal);
                    } else {
                        submitPending();
                    }
                });

                tableModal?.addEventListener('click', function (e) {
                    const btn = e.target.closest('[data-table-id]');
                    if (!btn) return;
                    state.tableId = btn.getAttribute('data-table-id');
                    state.tableName = btn.getAttribute('data-table-name') || '';
                    hideModal(tableModal);
                    submitPending();
                });

                document.getElementById('pos-delivery-confirm')?.addEventListener('click', function () {
                    const phone = document.getElementById('pos-delivery-phone')?.value.trim() || '';
                    const address = document.getElementById('pos-delivery-address')?.value.trim() || '';
                    if (phone === '' || address === '') {
                        showPosMessage('Enter delivery phone and address.', true);
                        return;
                    }
                    state.phone = phone;
                    state.address = address;
                    state.charge = document.getElementById('pos-delivery-charge')?.value || 0;
                    hideModal(deliveryModal);
                    submitPending();
                });

                // Escape closes the popup without touching the cart.
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') {
                        pendingForm = null;
                        closeAll();
                    }
                });
            })();            @endif

        })();
    </script>
    @endpush
@endsection
