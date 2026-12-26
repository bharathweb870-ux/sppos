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
        // Restaurant controls need both a restaurant POS template and the enabled restaurant module.
        $restaurantFlow = $isRestaurantTemplate && ($restaurantEnabled ?? false);
        // Same compact card grid for all 45 business types: 2 mobile, 3 tablet, 4 desktop, 5 large, 6 wide.
        $productGridClass = 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5 min-[1750px]:grid-cols-6';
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
            $restaurantFlow => 'Table / order note (optional)',
            $layoutKey === 'bulk_grid' => 'Customer / dispatch note (optional)',
            $layoutKey === 'service_jobs' => 'Job / staff note (optional)',
            $layoutKey === 'rental_assets' => 'Rental period / asset note (optional)',
            default => 'Hold note (optional)',
        };
        $activeCategory = $filters['category_id'] !== '' && $filters['category_id'] !== null
            ? $categories->firstWhere('id', (int) $filters['category_id'])
            : null;
        $activeCategoryName = $activeCategory->name ?? 'All items';
        $isAllCategories = $filters['category_id'] === '' || $filters['category_id'] === null;
        $posFlow = $isRestaurantTemplate ? 'food-beverage' : 'retail';
        $orderTypeChosen = session()->has('pos_order_type') && in_array(session('pos_order_type'), ['dine_in', 'takeaway', 'delivery'], true);
        $currentOrderType = session('pos_order_type', 'dine_in');
        $currentTableId = session('pos_restaurant_table_id');
        $currentTable = collect($restaurantTables ?? [])->firstWhere('id', (int) $currentTableId);
        $orderTypeLabels = ['dine_in' => 'Dine-in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'];
    @endphp

    <div class="kd-pos flex min-h-0 flex-1 flex-col gap-2 pb-[calc(76px+env(safe-area-inset-bottom))] sm:gap-3 lg:pb-0" data-pos-layout="{{ $layoutKey }}" data-pos-flow="{{ $posFlow }}">
        @if ($restaurantPlanBlocked ?? false)
            <div id="pos-restaurant-plan-blocked" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <p class="flex items-start gap-2">
                    <span class="material-symbols-outlined text-[20px]">info</span>
                    <span>Order type, table and KOT are off because your plan does not include industry modules. Upgrade to turn them on.</span>
                </p>
                <a href="{{ route('subscription.upgrade', ['feature' => 'industry_modules']) }}" class="rounded-lg bg-amber-900 px-3 py-1.5 text-xs font-bold text-white hover:opacity-90">View plans</a>
            </div>
        @endif
        <div id="pos-template-bar" class="flex flex-wrap items-center justify-between gap-1.5 rounded-xl border border-kd-outline/25 bg-white px-2.5 py-1.5 text-[11px] shadow-sm sm:gap-2 sm:px-4 sm:py-2 sm:text-xs">
            <div class="flex min-w-0 flex-wrap items-center gap-1.5 sm:gap-2">
                <span class="inline-flex max-w-full items-center gap-1 rounded-full bg-kd-primary-soft/15 px-2 py-0.5 font-bold text-kd-primary sm:px-3 sm:py-1">
                    <span class="material-symbols-outlined text-[14px] sm:text-[16px]">{{ $isRestaurantTemplate ? 'restaurant' : 'storefront' }}</span>
                    <span class="truncate">POS template: {{ $template['name'] }}</span>
                </span>
                <span class="hidden rounded-full bg-kd-surface-low px-3 py-1 font-semibold text-kd-secondary-text sm:inline">{{ $inventoryBadge }}</span>
                @if (! empty($template['is_fallback']))
                    <span class="hidden rounded-full bg-amber-100 px-3 py-1 font-semibold text-amber-800 sm:inline">Default template (safe fallback)</span>
                @endif
            </div>
            <p class="hidden text-kd-secondary-text md:block">{{ $workflowHint }}</p>
        </div>

        <div class="flex min-h-0 flex-1 flex-col gap-2 sm:gap-3 xl:flex-row">
            {{-- Left: category rail (same role as the reference POS side menu). --}}
            <aside id="pos-category-rail" class="hidden w-[220px] shrink-0 flex-col rounded-2xl border border-kd-outline/25 bg-kd-surface-low p-3 xl:flex">
                <div class="flex items-center gap-2 rounded-xl bg-white p-2.5 shadow-sm">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-kd-primary-soft text-white">
                        <span class="material-symbols-outlined text-[22px]">storefront</span>
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold leading-tight text-kd-on-surface">{{ $business->name }}</p>
                        <p class="truncate text-[11px] text-kd-secondary-text">{{ $branch->name ?? '' }}</p>
                    </div>
                </div>

                <p class="mt-4 px-2 text-[10px] font-black uppercase tracking-widest text-kd-secondary-text">Categories</p>
                <nav class="mt-1 flex-1 space-y-1 overflow-y-auto kd-scrollbar-hide">
                    <a href="{{ route('pos.index', ['q' => $filters['q']]) }}"
                       class="pos-category-link flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold transition {{ $isAllCategories ? 'border border-kd-primary/20 bg-white text-kd-primary shadow-sm' : 'text-kd-secondary-text hover:bg-white/60' }}">
                        <span class="material-symbols-outlined text-[18px]">grid_view</span>
                        <span class="truncate">All items</span>
                        <span class="ml-auto text-[11px] font-bold text-kd-secondary-text">{{ $products->count() }}</span>
                    </a>
                    @foreach ($categories as $category)
                        <a href="{{ route('pos.index', ['q' => $filters['q'], 'category_id' => $category->id]) }}"
                           class="pos-category-link flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold transition {{ (string) $filters['category_id'] === (string) $category->id ? 'border border-kd-primary/20 bg-white text-kd-primary shadow-sm' : 'text-kd-secondary-text hover:bg-white/60' }}">
                            <span class="material-symbols-outlined text-[18px]">label</span>
                            <span class="truncate">{{ $category->name }}</span>
                        </a>
                    @endforeach
                </nav>

                @if ($restaurantFlow && count($cart['lines']) > 0 && $orderTypeChosen)
                    <div class="mt-3 flex items-center justify-between gap-2 rounded-xl bg-white px-3 py-2 text-xs shadow-sm">
                        <span class="font-bold text-kd-on-surface">
                            {{ $orderTypeLabels[$currentOrderType] ?? 'Dine-in' }}
                            @if ($currentOrderType === 'dine_in' && $currentTable)
                                &middot; {{ $currentTable->name }}
                            @endif
                        </span>
                        <button type="button" data-open-order-type class="font-bold text-kd-primary hover:underline">Change</button>
                    </div>
                @endif
            </aside>

            {{-- Center: search, categories on mobile, product cards. --}}
            <section class="flex min-w-0 flex-1 flex-col gap-2 sm:gap-3">
                <div class="rounded-2xl border border-kd-outline/25 bg-white p-2 shadow-sm sm:p-3">
                    <div class="flex flex-col gap-1.5 sm:gap-2 lg:flex-row">
                        <form method="POST" action="{{ route('pos.scan') }}" class="flex flex-1 gap-1.5 sm:gap-2">
                            @csrf
                            <div class="relative flex-1">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-kd-secondary-text">
                                    <span class="material-symbols-outlined text-[18px] sm:text-[20px]">barcode_scanner</span>
                                </span>
                                <input id="barcode-input" name="barcode" type="text" autofocus autocomplete="off"
                                       placeholder="Scan barcode or search product..."
                                       class="h-10 w-full rounded-full border border-kd-outline/30 bg-kd-surface-low pl-9 pr-3 text-sm text-kd-on-surface placeholder:text-kd-secondary-text/60 focus:border-kd-primary-soft focus:bg-white focus:outline-none sm:h-auto sm:py-2.5 sm:pl-10 sm:pr-12 sm:text-[15px]">
                                <span class="absolute inset-y-0 right-4 hidden items-center text-[11px] font-bold text-kd-secondary-text sm:flex">F2</span>
                            </div>
                            <button type="submit" class="h-10 shrink-0 whitespace-nowrap rounded-full bg-kd-primary px-3.5 text-xs font-bold text-white transition hover:opacity-90 sm:h-auto sm:px-5 sm:text-sm">Add</button>
                        </form>

                        <form method="GET" action="{{ route('pos.index') }}" class="pos-search-form flex flex-1 items-center gap-1.5 sm:gap-2">
                            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search products..."
                                   class="h-10 min-w-0 w-full flex-1 rounded-full border border-kd-outline/30 bg-kd-surface-low px-3 text-sm text-kd-on-surface placeholder:text-kd-secondary-text/60 focus:border-kd-primary-soft focus:bg-white focus:outline-none sm:h-auto sm:px-4 sm:py-2.5 sm:text-[15px]">
                            <select name="category_id" class="hidden w-full rounded-full border border-kd-outline/30 bg-kd-surface-low px-3 py-2.5 text-sm text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none sm:block sm:w-auto">
                                <option value="">All categories</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="h-10 shrink-0 rounded-full border border-kd-outline/40 bg-white px-3 text-xs font-bold text-kd-on-surface hover:bg-kd-surface-low sm:h-auto sm:px-4 sm:py-2.5 sm:text-sm">Find</button>
                        </form>
                    </div>

                    <div id="pos-category-pills" class="mt-2 flex gap-1.5 overflow-x-auto pb-0.5 kd-scrollbar-hide sm:gap-2 xl:hidden">
                        <a href="{{ route('pos.index', ['q' => $filters['q']]) }}"
                           class="pos-category-link whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold transition sm:px-4 sm:py-1.5 sm:text-sm {{ $isAllCategories ? 'bg-kd-primary text-white' : 'border border-kd-outline/30 bg-white text-kd-secondary-text hover:bg-kd-surface-low' }}">All items</a>
                        @foreach ($categories as $category)
                            <a href="{{ route('pos.index', ['q' => $filters['q'], 'category_id' => $category->id]) }}"
                               class="pos-category-link whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold transition sm:px-4 sm:py-1.5 sm:text-sm {{ (string) $filters['category_id'] === (string) $category->id ? 'bg-kd-primary text-white' : 'border border-kd-outline/30 bg-white text-kd-secondary-text hover:bg-kd-surface-low' }}">{{ $category->name }}</a>
                        @endforeach
                    </div>
                </div>

                <div id="pos-product-grid" class="rounded-2xl border border-kd-outline/25 bg-kd-surface p-2 shadow-sm sm:p-4">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 sm:mb-3">
                        <h1 class="text-base font-extrabold text-kd-on-surface sm:text-2xl">
                            {{ $activeCategoryName }}
                            <span class="ml-1 text-xs font-semibold text-kd-secondary-text sm:text-sm">({{ $products->count() }} items)</span>
                        </h1>
                    </div>

                    <div class="grid gap-2 sm:gap-3 {{ $productGridClass }}">
                        @forelse ($products as $product)
                            @php
                                $stock = $product->variants->isNotEmpty() ? $product->variants->sum('stock_quantity') : (float) ($stockByProduct[$product->id] ?? 0);
                                $canAdd = ! (bool) $product->track_stock || $stock > 0;
                                $stockLabel = rtrim(rtrim(number_format((float) $stock, 3, '.', ''), '0'), '.');
                            @endphp
                            <article class="group flex min-w-0 flex-col overflow-hidden rounded-xl border border-kd-outline/25 bg-white shadow-sm transition hover:border-kd-primary-soft hover:shadow-md">
                                <div class="relative h-[100px] w-full shrink-0 overflow-hidden bg-kd-surface-low sm:h-[108px]">
                                    @if ($product->image_path)
                                        <img src="{{ route('products.image', $product) }}?v={{ md5($product->image_path) }}" alt="{{ $product->name }}"
                                             loading="lazy" class="h-full w-full object-cover transition duration-500 group-hover:scale-110" onerror="this.style.display='none'">
                                    @else
                                        <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-kd-surface-low to-kd-surface-container text-kd-secondary-text/50">
                                            <span class="material-symbols-outlined text-[32px]">inventory_2</span>
                                        </div>
                                    @endif
                                    @if ($product->track_stock && $stock <= 0)
                                        <span class="absolute left-1.5 top-1.5 rounded-md bg-red-600 px-1.5 py-0.5 text-[9.5px] font-bold uppercase tracking-wide text-white">Out of stock</span>
                                    @endif
                                </div>

                                <div class="flex flex-1 flex-col gap-1 p-2 sm:p-2.5">
                                    <h3 class="line-clamp-2 break-words text-[13.5px] font-bold leading-snug text-kd-on-surface" title="{{ $product->name }}">{{ $product->name }}</h3>
                                    <p class="truncate text-[10.5px] font-semibold text-kd-secondary-text">
                                        {{ $product->unit ? 'Unit: '.$product->unit : '' }}{{ $product->unit && $product->sku ? ' · ' : '' }}{{ $product->sku ? 'SKU '.$product->sku : '' }}
                                    </p>
                                    <div class="flex flex-wrap items-center justify-between gap-1">
                                        <span class="text-[13px] font-extrabold leading-tight text-kd-primary">{{ number_format((float) $product->selling_price, 2) }} <span class="text-[11px] font-bold">{{ $business->currency }}</span></span>
                                        @if (! $product->track_stock)
                                            <span class="rounded bg-kd-surface-low px-1.5 py-0.5 text-[9.5px] font-bold uppercase text-kd-tertiary">Service</span>
                                        @elseif ($stock > 0)
                                            <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[9.5px] font-bold text-emerald-700">{{ $stockLabel }} left</span>
                                        @endif
                                    </div>

                                    <form method="POST" action="{{ route('pos.cart.add') }}" class="pos-add-form mt-auto flex flex-col gap-1.5 pt-1">
                                        <input type="hidden" name="order_type" value="" data-order-type-input>
                                        @csrf
                                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                                        <input type="hidden" name="quantity" value="1">

                                        @if ($showVariantPicker && $product->variants->isNotEmpty())
                                            <select name="variant_id" required aria-label="Variant for {{ $product->name }}" class="w-full min-w-0 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-2 py-1.5 text-[11px] font-semibold text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                                                <option value="" disabled selected>Variant (required)</option>
                                                @foreach ($product->variants as $variant)
                                                    <option value="{{ $variant->id }}">{{ $variant->size }}/{{ $variant->color }} ({{ rtrim(rtrim(number_format((float) $variant->stock_quantity, 3), '0'), '.') }})</option>
                                                @endforeach
                                            </select>
                                        @endif

                                        @php $inStockSerials = $product->serials; @endphp
                                        @if ($showSerialPicker && $inStockSerials->isNotEmpty())
                                            <select name="serial_ids[]" required aria-label="Serial for {{ $product->name }}" class="w-full min-w-0 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-2 py-1.5 text-[11px] font-semibold text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                                                <option value="" disabled selected>Serial (required)</option>
                                                @foreach ($inStockSerials as $serial)
                                                    <option value="{{ $serial->id }}">{{ $serial->serial_number }}</option>
                                                @endforeach
                                            </select>
                                        @endif

                                        @if ($product->modifierGroups->isNotEmpty())
                                            <div class="flex flex-wrap gap-1" role="group" aria-label="Add-ons for {{ $product->name }}">
                                                @foreach ($product->modifierGroups as $group)
                                                    @foreach ($group->options as $option)
                                                        @if ($option->is_active)
                                                            <label class="cursor-pointer" title="{{ $group->name }}: {{ $option->name }}">
                                                                <input type="checkbox" name="modifiers[]" value="{{ $option->id }}" class="peer sr-only">
                                                                <span class="inline-block rounded-full border border-kd-outline/30 bg-kd-surface-low px-1.5 py-0.5 text-[10px] font-semibold text-kd-secondary-text transition peer-checked:border-kd-primary peer-checked:bg-kd-primary peer-checked:text-white">{{ $option->name }}@if ((float) $option->price_adjustment > 0) +{{ number_format((float) $option->price_adjustment, 2) }}@endif</span>
                                                            </label>
                                                        @endif
                                                    @endforeach
                                                @endforeach
                                            </div>
                                        @endif

                                        <button type="submit" @disabled(! $canAdd)
                                                class="kd-compact-btn flex h-8 w-full items-center justify-center gap-1 rounded-lg bg-kd-primary text-[13px] font-bold text-white transition hover:opacity-90 active:scale-[0.98] disabled:cursor-not-allowed disabled:bg-slate-300">
                                            <span class="material-symbols-outlined text-[16px]">add</span>
                                            Add
                                        </button>
                                    </form>
                                </div>
                            </article>
                        @empty
                            <div class="col-span-full rounded-xl border border-dashed border-kd-outline/40 bg-white p-8 text-center text-sm text-kd-secondary-text">
                                No active products match your search.
                            </div>
                        @endforelse
                    </div>
                </div>
            </section>

            {{-- Right: order ticket and payment actions. --}}
            <aside id="pos-cart" class="flex w-full flex-col rounded-2xl border border-kd-outline/25 bg-kd-surface-low shadow-sm xl:sticky xl:top-0 xl:max-h-[calc(100vh-1.5rem)] xl:w-[380px] xl:shrink-0 xl:overflow-hidden">
                <div class="flex shrink-0 items-center justify-between gap-2 px-4 pb-2 pt-4">
                    <div class="min-w-0">
                        <h2 class="text-xl font-extrabold text-kd-on-surface">Cart ({{ count($cart['lines']) }})</h2>
                        <p class="truncate text-xs text-kd-secondary-text">
                            Current: <span class="font-semibold text-kd-on-surface">{{ $customer?->name ?? 'Walk-in customer' }}</span>
                        </p>
                    </div>
                    <div class="flex items-center gap-1">
                        @if ($cart['lines'] !== [])
                            <form method="POST" action="{{ route('pos.cart.clear') }}" data-confirm="Clear all items from the cart?">
                                @csrf
                                <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-kd-outline/30 bg-white text-kd-secondary-text transition hover:border-red-200 hover:text-red-600" title="Clear cart" aria-label="Clear cart">
                                    <span class="material-symbols-outlined text-[20px]">delete</span>
                                </button>
                            </form>
                        @endif
                        <button type="button" id="pos-cart-close" class="inline-flex min-h-[44px] items-center rounded-lg border border-kd-outline/30 bg-white px-3 text-sm font-semibold text-kd-on-surface lg:hidden">Close</button>
                    </div>
                </div>

                <div class="shrink-0 px-4 pb-2">
                    <form method="POST" action="{{ route('pos.customer') }}" class="pos-customer-form flex gap-2">
                        @csrf
                        <select name="customer_id" class="w-full min-w-0 flex-1 rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm text-kd-on-surface focus:border-kd-primary-soft focus:outline-none">
                            <option value="">Walk-in customer</option>
                            @foreach ($customers as $option)
                                <option value="{{ $option->id }}" @selected($customer && $customer->id === $option->id)>{{ $option->name }}{{ $option->mobile ? ' ('.$option->mobile.')' : '' }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-semibold text-kd-on-surface hover:bg-kd-surface-container">Set</button>
                    </form>
                    @if ($tenantContext->hasPermission('customers.create'))
                        <button type="button" onclick="document.getElementById('quick-customer').classList.toggle('hidden')" class="mt-2 inline-flex items-center gap-1 text-xs font-bold text-kd-primary hover:underline">
                            <span class="material-symbols-outlined text-[16px]">person_add</span>
                            Quick add customer
                        </button>
                        <div id="quick-customer" class="mt-2 hidden rounded-xl border border-kd-outline/25 bg-white p-3">
                            <form method="POST" action="{{ route('customers.store') }}" class="grid gap-2">
                                @csrf
                                <input type="hidden" name="select_for_pos" value="1">
                                <input name="name" type="text" required placeholder="Name" maxlength="120" class="rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                                <input name="mobile" type="text" placeholder="Mobile (optional)" maxlength="30" class="rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                                <button type="submit" class="rounded-lg bg-kd-on-surface px-3 py-2 text-sm font-bold text-white hover:opacity-90">Add and select</button>
                            </form>
                        </div>
                    @endif
                </div>

                <div class="min-h-[120px] flex-1 overflow-y-auto px-4 pb-6 kd-scrollbar-hide lg:min-h-0 lg:flex-1 lg:overflow-auto">
                    @if ($cart['lines'] === [])
                        <div class="kd-ticket rounded-t-xl bg-white p-6 text-center shadow-sm">
                            <span class="material-symbols-outlined text-[32px] text-kd-secondary-text/50">receipt_long</span>
                            <p class="mt-1 text-sm text-kd-secondary-text">The cart is empty. Scan a barcode or add a product.</p>
                        </div>
                    @else
                        <div class="kd-ticket rounded-t-xl bg-white p-3 shadow-sm">
                            <div class="space-y-3">
                                @foreach ($cart['lines'] as $line)
                                    <div class="pos-cart-line">
                                                                                    <form method="POST" action="{{ route('pos.cart.update') }}" data-line-price="{{ $line['price'] }}" class="pos-update-form grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-1.5 lg:flex lg:flex-nowrap lg:gap-2">
                                            @csrf
                                            <input type="hidden" name="line_key" value="{{ $line['line_key'] }}">
                                            <input type="hidden" name="product_id" value="{{ $line['product_id'] }}">
                                            <input type="hidden" name="variant_id" value="{{ $line['variant_id'] }}">
                                            <div class="order-1 flex min-w-0 items-center gap-2 lg:flex-1">
                                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-kd-primary-soft/15 text-xs font-extrabold text-kd-primary">
                                                    {{ strtoupper(substr($line['name'], 0, 2)) }}
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-sm font-bold text-kd-on-surface">
                                                        {{ $line['name'] }}
                                                        @unless ($line['is_active'])
                                                            <span class="ml-1 rounded bg-amber-100 px-1 py-0.5 text-[9px] font-medium text-amber-800">Inactive</span>
                                                        @endunless
                                                    </p>
                                                    <p class="truncate text-[11px] text-kd-secondary-text">{{ number_format($line['price'], 2) }} {{ $business->currency }} / {{ $line['unit'] }}</p>
                                                    @if (! empty($line['modifiers']))
                                                        <div class="mt-1 flex flex-wrap gap-1">
                                                            @foreach ((array) $line['modifiers'] as $modifier)
                                                                <span class="rounded-sm bg-kd-surface-low px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-kd-secondary-text">{{ is_array($modifier) ? ($modifier['name'] ?? '') : $modifier }}</span>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                            <button type="button" class="pos-remove-trigger kd-qty-btn order-2 flex h-9 w-9 shrink-0 items-center justify-center justify-self-end text-kd-secondary-text transition hover:text-red-600 lg:order-5" aria-label="Remove"
                                                    data-remove-line="{{ $line['line_key'] }}" data-remove-product="{{ $line['product_id'] }}" data-remove-variant="{{ $line['variant_id'] }}">
                                                <span class="material-symbols-outlined text-[19px]">close</span>
                                            </button>
                                            <div class="order-3 col-start-1 flex flex-wrap items-center gap-1.5 lg:order-2 lg:col-auto lg:shrink-0 lg:gap-1">
                                                <div class="flex items-center gap-1">
                                                    <button type="button" data-qty-step="-1" aria-label="Decrease quantity"
                                                            class="kd-qty-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kd-outline/25 bg-kd-surface-low text-base font-bold text-kd-primary transition hover:bg-white lg:h-8 lg:w-8">&minus;</button>
                                                    <input name="quantity" type="number" step="0.001" min="0" inputmode="decimal" aria-label="Quantity" value="{{ rtrim(rtrim(number_format($line['quantity'], 3, '.', ''), '0'), '.') }}"
                                                           class="h-9 w-14 rounded-lg border border-kd-outline/25 bg-kd-surface-low px-1 text-center text-sm font-bold text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none lg:h-8 lg:w-12">
                                                    <button type="button" data-qty-step="1" aria-label="Increase quantity"
                                                            class="kd-qty-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kd-outline/25 bg-kd-surface-low text-base font-bold text-kd-primary transition hover:bg-white lg:h-8 lg:w-8">+</button>
                                                </div>
                                                <input name="discount" type="hidden" value="{{ number_format($line['discount'], 2, '.', '') }}">
                                            </div>
                                            <div class="order-4 text-right lg:order-3 lg:shrink-0">
                                                <p class="text-sm font-extrabold text-kd-on-surface">{{ number_format($line['line_total'], 2) }}</p>
                                            </div>
                                        </form>
                                        <form method="POST" action="{{ route('pos.cart.remove') }}" class="pos-remove-form hidden">
                                            @csrf
                                            <input type="hidden" name="line_key" value="{{ $line['line_key'] }}">
                                            <input type="hidden" name="product_id" value="{{ $line['product_id'] }}">
                                            <input type="hidden" name="variant_id" value="{{ $line['variant_id'] }}">
                                        </form>
                                    </div>
                                    @if (! $loop->last)
                                        <div class="border-t border-dashed border-kd-outline/50"></div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="shrink-0 rounded-b-2xl bg-kd-surface-high/70 p-4">
                    @if ($restaurantFlow && count($cart['lines']) > 0 && $orderTypeChosen)
                        <div class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-kd-outline/25 bg-white px-3 py-2 text-sm">
                            <span class="font-semibold text-kd-on-surface">
                                {{ $orderTypeLabels[$currentOrderType] ?? 'Dine-in' }}
                                @if ($currentOrderType === 'dine_in' && $currentTable)
                                    &middot; {{ $currentTable->name }}
                                @endif
                            </span>
                            <button type="button" data-open-order-type class="min-h-[36px] text-xs font-bold text-kd-primary hover:underline">Change</button>
                        </div>
                    @endif

                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between text-kd-secondary-text"><dt>Subtotal</dt><dd class="font-semibold">{{ number_format($cart['subtotal'], 2) }}</dd></div>
                        <div class="flex justify-between text-kd-secondary-text"><dt>Discount</dt><dd class="font-semibold">-{{ number_format($cart['discount_total'], 2) }}</dd></div>
                        <div class="flex justify-between text-kd-secondary-text"><dt>Tax</dt><dd class="font-semibold">{{ number_format($cart['tax_total'], 2) }}</dd></div>
                        <div class="flex items-center justify-between border-t border-kd-outline/40 pt-2 text-kd-on-surface">
                            <dt class="text-lg font-bold">Total</dt>
                            <dd class="text-2xl font-extrabold text-kd-primary">{{ number_format($cart['total'], 2) }} {{ $business->currency }}</dd>
                        </div>
                    </dl>

                    @if ($tenantContext->hasPermission('sales.hold') || $tenantContext->hasPermission('sales.discount'))
                        <div class="mt-3 flex gap-2">
                            @if ($tenantContext->hasPermission('sales.discount'))
                                <button type="button" id="pos-discount-open" class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-kd-surface-low">
                                    <span class="material-symbols-outlined text-[18px]">sell</span>
                                    Discount
                                    @if (($cart['cart_discount'] ?? 0) > 0)
                                        <span class="rounded-full bg-kd-primary-soft/15 px-1.5 py-0.5 text-[10px] font-bold text-kd-primary">-{{ number_format($cart['cart_discount'], 2) }}</span>
                                    @endif
                                </button>
                            @endif
                            @if ($tenantContext->hasPermission('sales.hold'))
                                <form method="POST" action="{{ route('pos.hold') }}" class="pos-hold-form flex min-w-0 flex-1 gap-2">
                                    @csrf
                                    <input name="note" type="text" placeholder="{{ $holdNotePlaceholder }}" maxlength="255" class="min-w-0 flex-1 rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm focus:border-kd-primary-soft focus:outline-none">
                                    <button type="submit" class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-kd-surface-low">
                                        <span class="material-symbols-outlined text-[18px]">pause_circle</span>
                                        Hold order
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif

                    @if ($restaurantFlow)
                        <form method="POST" action="{{ route('pos.send-kitchen') }}" class="pos-send-kitchen-form mt-2">
                            @csrf
                            <button type="submit" class="flex w-full items-center justify-center gap-1.5 rounded-lg border border-kd-primary/30 bg-white px-3 py-2.5 text-sm font-bold text-kd-primary hover:bg-kd-primary/5">
                                <span class="material-symbols-outlined text-[19px]">room_service</span>
                                Send to Kitchen / Create KOT
                            </button>
                        </form>
                        @php($kotId = session('pos_pending_kitchen_order_id') ?: session('pos_last_kitchen_order_id'))
                        <a id="pos-print-kot" href="{{ $kotId ? route('restaurant.orders.kot', $kotId) : '#' }}" target="_blank" rel="noopener"
                           class="mt-2 flex w-full items-center justify-center gap-1.5 rounded-lg border border-kd-outline/30 bg-white px-3 py-2.5 text-sm font-bold text-kd-on-surface hover:bg-kd-surface-low {{ $kotId ? '' : 'hidden' }}">
                            <span class="material-symbols-outlined text-[19px]">receipt</span>
                            Print KOT
                        </a>
                    @elseif (session('pos_last_kitchen_order_id'))
                        <a href="{{ route('restaurant.orders.kot', session('pos_last_kitchen_order_id')) }}" target="_blank"
                           class="mt-2 flex w-full items-center justify-center gap-1.5 rounded-lg border border-kd-outline/30 bg-white px-3 py-2.5 text-sm font-bold text-kd-on-surface hover:bg-kd-surface-low">
                            Print KOT
                        </a>
                    @endif

                    <a href="{{ route('pos.payment') }}" class="mt-2 flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-kd-primary-soft px-4 text-base font-extrabold text-white shadow-md transition hover:opacity-90 active:scale-[0.98]">
                        Proceed to Payment
                        <span class="material-symbols-outlined">arrow_forward</span>
                    </a>
                </div>
            </aside>
        </div>

        {{-- Discount modal --}}
        <div id="pos-discount-modal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-kd-on-surface/50 p-4">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl">
                <h3 class="text-lg font-extrabold text-kd-on-surface">Apply Discount</h3>
                <div class="mt-4 space-y-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-kd-secondary-text">Discount Type</p>
                        <div class="mt-1 flex gap-2">
                            <button type="button" data-discount-modal-type="percent" class="flex-1 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-white">Percentage %</button>
                            <button type="button" data-discount-modal-type="amount" class="flex-1 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-white">Amount {{ $business->currency }}</button>
                        </div>
                    </div>
                    <div>
                        <label class="text-xs font-bold uppercase tracking-wide text-kd-secondary-text">Discount Value</label>
                        <input id="pos-discount-modal-value" type="number" step="0.01" min="0" inputmode="decimal" class="mt-1 w-full rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-bold text-kd-on-surface focus:border-kd-primary-soft focus:outline-none" placeholder="Enter value">
                        <p id="pos-discount-modal-calc" class="mt-1 text-xs font-semibold text-kd-secondary-text"></p>
                    </div>
                </div>
                <div class="mt-5 flex gap-2">
                    <button type="button" id="pos-discount-modal-cancel" class="flex-1 rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-kd-surface-low">Cancel</button>
                    <button type="button" id="pos-discount-modal-apply" class="flex-1 rounded-lg bg-kd-primary-soft px-3 py-2 text-sm font-bold text-white shadow-md hover:opacity-90">Apply Discount</button>
                </div>
                <button type="button" id="pos-discount-modal-remove" class="mt-3 w-full text-center text-xs font-bold text-red-600 hover:underline">Remove discount</button>
            </div>
        </div>

        <div id="pos-cart-backdrop" class="fixed inset-0 z-[65] hidden bg-kd-on-surface/50 lg:hidden"></div>

        {{-- Mobile cart bar: always reachable on small screens --}}
        <div id="pos-mobile-bar" class="fixed inset-x-0 bottom-0 z-40 flex items-center gap-2 border-t border-kd-outline/30 bg-white px-3 py-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))] shadow-[0_-4px_16px_rgba(15,23,42,0.10)] lg:hidden">
            <button type="button" id="pos-cart-open" class="flex min-h-[48px] min-w-0 flex-1 items-center justify-between gap-2 rounded-xl border border-kd-outline/25 bg-kd-surface-low px-3 text-left">
                <span class="shrink-0 text-sm font-bold text-kd-on-surface">Cart ({{ count($cart['lines']) }})</span>
                <span class="truncate text-base font-extrabold text-kd-primary">{{ number_format($cart['total'], 2) }} {{ $business->currency }}</span>
            </button>
            <a href="{{ route('pos.payment') }}" class="flex min-h-[48px] shrink-0 items-center justify-center rounded-xl bg-kd-primary-soft px-4 text-sm font-bold text-white hover:opacity-90">Pay</a>
        </div>
    </div>

    @if ($restaurantFlow)
        <div id="pos-order-type-modal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-kd-on-surface/50 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="pos-order-type-title">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl">
                <h3 id="pos-order-type-title" class="text-lg font-extrabold text-kd-on-surface">How will this order be served?</h3>
                <p class="mt-1 text-sm text-kd-secondary-text">Choose an order type to start the order.</p>
                <div class="mt-4 grid gap-2">
                    <button type="button" data-order-type="dine_in" class="flex min-h-[52px] items-center justify-center gap-2 rounded-xl bg-kd-primary-soft px-4 text-sm font-bold text-white hover:opacity-90">
                        <span class="material-symbols-outlined">restaurant</span> Dine-in
                    </button>
                    <button type="button" data-order-type="takeaway" class="flex min-h-[52px] items-center justify-center gap-2 rounded-xl border border-kd-outline/40 bg-white px-4 text-sm font-bold text-kd-on-surface hover:border-kd-primary-soft hover:bg-kd-primary-soft/5">
                        <span class="material-symbols-outlined">takeout_dining</span> Takeaway
                    </button>
                    <button type="button" data-order-type="delivery" class="flex min-h-[52px] items-center justify-center gap-2 rounded-xl border border-kd-outline/40 bg-white px-4 text-sm font-bold text-kd-on-surface hover:border-kd-primary-soft hover:bg-kd-primary-soft/5">
                        <span class="material-symbols-outlined">delivery_dining</span> Delivery
                    </button>
                </div>
                <button type="button" data-close-modal class="mt-3 min-h-[44px] w-full text-sm font-semibold text-kd-secondary-text hover:underline">Cancel</button>
            </div>
        </div>

        <div id="pos-table-modal" class="fixed inset-0 z-[85] hidden items-center justify-center bg-kd-on-surface/50 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="pos-table-title">
            <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
                <div class="flex items-center justify-between">
                    <h3 id="pos-table-title" class="text-lg font-extrabold text-kd-on-surface">Select a table</h3>
                    <button type="button" data-close-modal class="text-sm font-semibold text-kd-secondary-text hover:underline">Cancel</button>
                </div>
                <p class="mt-1 text-sm text-kd-secondary-text">Select a table for Dine-in, or skip for no table.</p>
                <div class="mt-4 grid max-h-[60vh] grid-cols-2 gap-2 overflow-y-auto sm:grid-cols-3">
                    @forelse ($restaurantTables as $table)
                        <button type="button" data-table-id="{{ $table->id }}" data-table-name="{{ $table->name }}"
                                class="min-h-[52px] rounded-xl border border-kd-outline/40 bg-white px-2 py-2 text-sm font-bold text-kd-on-surface hover:border-kd-primary-soft hover:bg-kd-primary-soft/5">
                            {{ $table->name }}
                        </button>
                    @empty
                        <p class="col-span-full rounded-xl border border-dashed border-kd-outline/40 bg-kd-surface-low p-4 text-center text-sm text-kd-secondary-text">No tables are set up for this branch.</p>
                    @endforelse
                </div>
                <button type="button" data-table-skip class="mt-3 min-h-[44px] w-full rounded-xl border border-kd-outline/40 bg-white text-sm font-semibold text-kd-secondary-text hover:bg-kd-surface-low">No table (skip)</button>
            </div>
        </div>

        <div id="pos-delivery-modal" class="fixed inset-0 z-[85] hidden items-center justify-center bg-kd-on-surface/50 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="pos-delivery-title">
            <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
                <div class="flex items-center justify-between">
                    <h3 id="pos-delivery-title" class="text-lg font-extrabold text-kd-on-surface">Delivery details</h3>
                    <button type="button" data-close-modal class="text-sm font-semibold text-kd-secondary-text hover:underline">Cancel</button>
                </div>
                <div class="mt-4 grid gap-2">
                    <input id="pos-delivery-phone" type="text" maxlength="30" placeholder="Phone number" class="rounded-xl border border-kd-outline/40 bg-kd-surface-low px-3 py-2.5 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                    <input id="pos-delivery-address" type="text" maxlength="500" placeholder="Delivery address" class="rounded-xl border border-kd-outline/40 bg-kd-surface-low px-3 py-2.5 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                    <input id="pos-delivery-charge" type="number" step="0.01" min="0" placeholder="Delivery charge (optional)" class="rounded-xl border border-kd-outline/40 bg-kd-surface-low px-3 py-2.5 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                </div>
                <button type="button" id="pos-delivery-confirm" class="mt-4 min-h-[48px] w-full rounded-xl bg-kd-primary-soft px-4 text-sm font-bold text-white hover:opacity-90">Continue</button>
            </div>
        </div>
    @endif

    @push('scripts')
    <script>
        (function () {
            const barcode = document.getElementById('barcode-input');
            if (barcode && window.matchMedia('(min-width: 1024px)').matches) barcode.focus();

            const quickCustomer = document.getElementById('quick-customer');

            function csrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || document.querySelector('input[name="_token"]')?.value || '';
            }

            function showPosMessage(message, isError) {
                let box = document.getElementById('pos-message');
                if (!box) {
                    box = document.createElement('div');
                    box.id = 'pos-message';
                    box.setAttribute('role', 'status');
                    document.body.appendChild(box);
                }
                box.textContent = message;
                box.className = 'fixed left-1/2 top-4 z-[120] flex -translate-x-1/2 items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold shadow-lg ' + (isError ? 'bg-red-600 text-white' : 'bg-emerald-600 text-white');
                box.classList.remove('hidden');
                clearTimeout(window.__posMsgTimer);
                window.__posMsgTimer = setTimeout(function () { box.classList.add('hidden'); }, 3500);
            }

            // Mobile cart bottom sheet. Query the cart each time because AJAX replaces it.
            function openCart() {
                const cart = document.getElementById('pos-cart');
                if (!cart || window.innerWidth >= 1024) return;
                cart.classList.add('is-open');
                document.getElementById('pos-cart-backdrop')?.classList.remove('hidden');
                document.body.classList.add('pos-cart-open');
            }

            function closeCart() {
                document.getElementById('pos-cart')?.classList.remove('is-open');
                document.getElementById('pos-cart-backdrop')?.classList.add('hidden');
                document.body.classList.remove('pos-cart-open');
            }

            document.addEventListener('click', function (event) {
                if (event.target.closest('#pos-cart-open')) { openCart(); return; }
                if (event.target.closest('#pos-cart-close')) { closeCart(); return; }
                if (event.target.closest('#pos-cart-backdrop')) { closeCart(); }
            });

            window.matchMedia('(min-width: 1024px)').addEventListener('change', function (e) {
                if (e.matches) closeCart();
            });

            // Cart requests run one at a time, in tap order, so quick taps never race.
            let cartChain = Promise.resolve();
            function queueCartTask(task) {
                const run = function () { return Promise.resolve().then(task); };
                cartChain = cartChain.then(run, run);
                return cartChain;
            }

            async function refreshCart() {
                try {
                    const res = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, cache: 'no-store' });
                    if (!res.ok) throw new Error('refresh failed');
                    const html = await res.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const newCart = doc.getElementById('pos-cart');
                    const oldCart = document.getElementById('pos-cart');
                    if (newCart && oldCart) {
                        const wasOpen = oldCart.classList.contains('is-open');
                        const scroller = oldCart.querySelector('.overflow-y-auto');
                        const scrollTop = scroller ? scroller.scrollTop : 0;
                        // Keep the mobile bottom sheet open after the cart DOM is replaced.
                        if (wasOpen) newCart.classList.add('is-open');
                        oldCart.replaceWith(newCart);
                        if (wasOpen) {
                            document.getElementById('pos-cart-backdrop')?.classList.remove('hidden');
                            document.body.classList.add('pos-cart-open');
                        } else {
                            closeCart();
                        }
                        const newScroller = newCart.querySelector('.overflow-y-auto');
                        if (newScroller) newScroller.scrollTop = scrollTop;
                        // An empty cart means the order is finished: start the next order fresh.
                        if (newCart.querySelectorAll('.pos-cart-line').length === 0) {
                            document.dispatchEvent(new CustomEvent('pos:cart-empty'));
                        }
                    }

                    // Update the mobile cart bar total if present.
                    const newMobile = doc.getElementById('pos-mobile-bar');
                    const oldMobile = document.getElementById('pos-mobile-bar');
                    if (newMobile && oldMobile) oldMobile.replaceWith(newMobile);
                } catch (e) {
                    showPosMessage('Could not refresh the cart. Reload the page to try again.', true);
                }
            }

            // Cart-level discount modal.
            (function () {
                const modal = document.getElementById('pos-discount-modal');
                if (!modal) return;
                const valueInput = document.getElementById('pos-discount-modal-value');
                const calc = document.getElementById('pos-discount-modal-calc');
                const applyBtn = document.getElementById('pos-discount-modal-apply');
                const cancelBtn = document.getElementById('pos-discount-modal-cancel');
                const removeBtn = document.getElementById('pos-discount-modal-remove');
                let type = 'percent';

                function setType(t) {
                    type = t;
                    modal.querySelectorAll('[data-discount-modal-type]').forEach(function (b) {
                        const selected = b.getAttribute('data-discount-modal-type') === t;
                        b.classList.toggle('bg-kd-primary-soft', selected);
                        b.classList.toggle('text-white', selected);
                        b.classList.toggle('bg-kd-surface-low', !selected);
                        b.classList.toggle('text-kd-on-surface', !selected);
                    });
                    updateCalc();
                }

                function updateCalc() {
                    if (!calc) return;
                    const val = parseFloat(valueInput.value);
                    const safe = Number.isFinite(val) && val >= 0 ? val : 0;
                    // Subtotal from the cart DOM.
                    let subtotal = 0;
                    const subEl = Array.from(document.querySelectorAll('#pos-cart dt')).find(function (d) { return d.textContent.trim() === 'Subtotal'; });
                    if (subEl) { const dd = subEl.nextElementSibling; if (dd) subtotal = parseFloat(dd.textContent.replace(/[^0-9.]/g, '')) || 0; }
                    let amount = 0;
                    if (type === 'percent') amount = (subtotal * safe) / 100;
                    else amount = safe;
                    if (!Number.isFinite(amount) || amount < 0) amount = 0;
                    calc.textContent = type === 'percent' ? 'Calculated discount: ' + amount.toFixed(2) : '';
                }

                function openModal() {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    valueInput.value = '';
                    calc.textContent = '';
                    setType('percent');
                }
                function closeModal() {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }

                // The Discount button is inside the cart, which AJAX replaces, so delegate the click.
                document.addEventListener('click', function (e) { if (e.target.closest('#pos-discount-open')) openModal(); });
                cancelBtn.addEventListener('click', closeModal);
                modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
                modal.querySelectorAll('[data-discount-modal-type]').forEach(function (b) {
                    b.addEventListener('click', function () { setType(b.getAttribute('data-discount-modal-type')); });
                });
                valueInput.addEventListener('input', updateCalc);
                valueInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') { e.preventDefault(); applyBtn.click(); }
                });

                applyBtn.addEventListener('click', async function () {
                    const val = parseFloat(valueInput.value);
                    if (!Number.isFinite(val) || val < 0) { showPosMessage('Enter a valid discount value.', true); return; }
                    const token = csrfToken();
                    const res = await fetch('{{ route('pos.cart.discount') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                        body: new URLSearchParams({ _token: token, type: type, value: val })
                    });
                    if (!res.ok) { showPosMessage('Could not apply discount.', true); return; }
                    closeModal();
                    await refreshCart();
                    showPosMessage('Discount applied.', false);
                });

                removeBtn.addEventListener('click', async function () {
                    const token = csrfToken();
                    const res = await fetch('{{ route('pos.cart.discount.clear') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                        body: new URLSearchParams({ _token: token })
                    });
                    if (!res.ok) { showPosMessage('Could not remove discount.', true); return; }
                    closeModal();
                    await refreshCart();
                    showPosMessage('Discount removed.', false);
                });
            })();

            function syncDiscount(form) {
                if (!form) return;
                const typeSel = form.querySelector('[data-discount-type]');
                const valueInput = form.querySelector('[data-discount-value]');
                const hidden = form.querySelector('[data-discount-amount]');
                if (!typeSel || !valueInput || !hidden) return;
                const type = typeSel.value;
                const val = parseFloat(valueInput.value);
                const safeVal = Number.isFinite(val) && val >= 0 ? val : 0;
                const qtyInput = form.querySelector('input[name="quantity"]');
                const qty = parseFloat(qtyInput ? qtyInput.value : '0');
                const safeQty = Number.isFinite(qty) && qty >= 0 ? qty : 0;
                const price = parseFloat(form.dataset.linePrice || '0');
                let amount = 0;
                if (type === 'percent') {
                    amount = (price * safeQty * safeVal) / 100;
                } else {
                    amount = safeVal;
                }
                if (!Number.isFinite(amount) || amount < 0) amount = 0;
                amount = Math.round(amount * 100) / 100;
                hidden.value = amount.toFixed(2);
            }

            async function submitCartForm(form, options) {
                if (!form) return null;
                const opts = options || {};
                if (form.classList && form.classList.contains('pos-update-form')) syncDiscount(form);
                if (!opts.force && form.dataset.submitting === '1') return null;
                form.dataset.submitting = '1';
                const btn = form.querySelector('button[type="submit"]');
                const originalHtml = btn ? btn.innerHTML : '';
                if (btn) { btn.disabled = true; }
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: new FormData(form),
                    });
                    let data = null;
                    try { data = await res.json(); } catch (e) { data = null; }
                    if (!res.ok) {
                        let message = 'Request failed. Please try again.';
                        if (data && data.errors) {
                            const first = Object.values(data.errors)[0];
                            if (Array.isArray(first) && first.length) message = first[0];
                        } else if (data && data.message) {
                            message = data.message;
                        }
                        showPosMessage(message, true);
                        // Restore the server state after a rejected update.
                        await refreshCart();
                        return null;
                    }
                    if (data && data.message) showPosMessage(data.message, false);
                    if (opts.resetModifiers) {
                        form.querySelectorAll('input[type="checkbox"][name="modifiers[]"]').forEach(function (box) { box.checked = false; });
                    }
                    await refreshCart();
                    return data;
                } catch (e) {
                    showPosMessage('Network error. Please try again.', true);
                    return null;
                } finally {
                    form.dataset.submitting = '';
                    if (btn) { btn.disabled = false; btn.innerHTML = originalHtml; }
                }
            }

            // Delegated submit handlers: they keep working after the cart or grid is replaced.
            document.addEventListener('submit', function (event) {
                const form = event.target;
                if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;

                if (form.classList.contains('pos-add-form')) {
                    event.preventDefault();
                    submitCartForm(form, { resetModifiers: true });
                    return;
                }
                if (form.classList.contains('pos-update-form') || form.classList.contains('pos-remove-form') || form.classList.contains('pos-customer-form')) {
                    event.preventDefault();
                    queueCartTask(function () { return submitCartForm(form, { force: true }); });
                    return;
                }
                if (form.classList.contains('pos-hold-form')) {
                    event.preventDefault();
                    submitCartForm(form).then(function (data) {
                        if (data && data.ok) document.dispatchEvent(new CustomEvent('pos:order-reset'));
                    });
                }
            });

            // Live-update the converted amount while typing a percentage.
            document.addEventListener('input', function (event) {
                const target = event.target;
                if (!target || !target.matches) return;
                if (target.matches('.pos-update-form [data-discount-value], .pos-update-form [data-discount-type], .pos-update-form input[name="quantity"]')) {
                    const form = target.closest('.pos-update-form');
                    if (form) syncDiscount(form);
                }
            });

            // Quantity and discount changes update the cart by AJAX.
            document.addEventListener('change', function (event) {
                const target = event.target;
                if (!target || !target.matches) return;
                if (target.matches('.pos-update-form [data-discount-type], .pos-update-form [data-discount-value]')) {
                    const form = target.closest('.pos-update-form');
                    if (form) {
                        const typeSel = form.querySelector('[data-discount-type]');
                        const valueInput = form.querySelector('[data-discount-value]');
                        const hidden = form.querySelector('[data-discount-amount]');
                        // Switching to %: clear the value so an amount is not treated as a percent.
                        if (target === typeSel && typeSel && typeSel.value === 'percent') {
                            if (valueInput) valueInput.value = '';
                            if (hidden) hidden.value = '0.00';
                            syncDiscount(form);
                        }
                        // Entering a percent: convert it to an amount and switch back to Amt.
                        if (target !== typeSel && typeSel && typeSel.value === 'percent' && valueInput && valueInput.value !== '') {
                            syncDiscount(form);
                            if (hidden) valueInput.value = hidden.value;
                            typeSel.value = 'amount';
                            syncDiscount(form);
                        }
                        // Switching to Amt: show the current amount.
                        if (target === typeSel && typeSel && typeSel.value === 'amount' && valueInput && hidden) {
                            syncDiscount(form);
                            valueInput.value = hidden.value;
                            syncDiscount(form);
                        }
                        syncDiscount(form);
                        queueCartTask(function () { return submitCartForm(form, { force: true }); });
                    }
                    return;
                }
                if (target.matches('.pos-update-form input[name="quantity"], .pos-update-form input[name="discount"]')) {
                    const form = target.closest('.pos-update-form');
                    if (form) queueCartTask(function () { return submitCartForm(form, { force: true }); });
                    return;
                }
                if (target.matches('.pos-customer-form select[name="customer_id"]')) {
                    const form = target.closest('.pos-customer-form');
                    if (form) queueCartTask(function () { return submitCartForm(form, { force: true }); });
                }
            });

            // Quantity +/- buttons: update the input at once, then send queued requests in tap order.
            document.addEventListener('click', function (event) {
                const btn = event.target.closest('[data-qty-step]');
                if (!btn) return;
                event.preventDefault();
                const form = btn.closest('.pos-update-form');
                if (!form) return;
                const input = form.querySelector('input[name="quantity"]');
                if (!input) return;
                const step = parseFloat(btn.getAttribute('data-qty-step')) || 0;
                const current = parseFloat(input.value) || 0;
                const next = Math.max(0, Math.round((current + step) * 1000) / 1000);
                if (next === current) return;
                input.value = next;
                if (form.__qtyQueued) return;
                form.__qtyQueued = true;
                queueCartTask(function () {
                    form.__qtyQueued = false;
                    return submitCartForm(form, { force: true });
                });
            });

            // Remove buttons open the hidden remove form.
            document.addEventListener('click', function (event) {
                const btn = event.target.closest('.pos-remove-trigger');
                if (!btn) return;
                event.preventDefault();
                const line = btn.closest('.pos-cart-line');
                const form = line ? line.querySelector('.pos-remove-form') : null;
                if (!form || form.__removeQueued) return;
                form.__removeQueued = true;
                queueCartTask(function () {
                    form.__removeQueued = false;
                    return submitCartForm(form, { force: true });
                });
            });

            // Send to Kitchen / Create KOT (AJAX, delegated so it survives cart refresh).
            function showPrintKot(kotUrl) {
                let link = document.getElementById('pos-print-kot');
                if (!link) {
                    const anchor = document.createElement('a');
                    anchor.id = 'pos-print-kot';
                    anchor.target = '_blank';
                    anchor.rel = 'noopener';
                    anchor.textContent = 'Print KOT';
                    anchor.className = 'mt-2 flex w-full items-center justify-center gap-1.5 rounded-lg border border-kd-outline/30 bg-white px-3 py-2.5 text-sm font-bold text-kd-on-surface hover:bg-kd-surface-low';
                    const pay = document.querySelector('a[href$="/pos/payment"]');
                    if (pay && pay.parentNode) pay.parentNode.insertBefore(anchor, pay);
                    else document.getElementById('pos-cart')?.appendChild(anchor);
                    link = anchor;
                }
                link.href = kotUrl;
                link.setAttribute('href', kotUrl);
                link.classList.remove('hidden');
            }

            document.addEventListener('submit', function (event) {
                const form = event.target.closest('.pos-send-kitchen-form');
                if (!form) return;
                event.preventDefault();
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
                    if (data && data.ok) {
                        showPosMessage(data.message || 'Kitchen order sent successfully.', false);
                        return refreshCart().then(function () { if (data.kot_url) showPrintKot(data.kot_url); });
                    }
                    showPosMessage((data && data.message) ? data.message : 'Unable to create KOT. Please try again.', true);
                }).catch(function () {
                    showPosMessage('Unable to create KOT. Please try again.', true);
                }).finally(function () {
                    form.dataset.submitting = '';
                    if (btn) { btn.disabled = false; btn.textContent = original; }
                });
            });

            // AJAX product search and category filter.
            async function reloadGrid(url) {
                try {
                    const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } });
                    if (!res.ok) throw new Error('grid failed');
                    const html = await res.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    ['pos-product-grid', 'pos-category-pills', 'pos-category-rail'].forEach(function (id) {
                        const fresh = doc.getElementById(id);
                        const current = document.getElementById(id);
                        if (fresh && current) current.replaceWith(fresh);
                    });
                    history.replaceState(null, '', url);
                } catch (e) { window.location.href = url; }
            }

            document.addEventListener('click', function (event) {
                const link = event.target.closest('.pos-category-link');
                if (!link) return;
                event.preventDefault();
                reloadGrid(link.href);
            });

            document.addEventListener('submit', function (event) {
                const form = event.target.closest('.pos-search-form');
                if (!form) return;
                event.preventDefault();
                const params = new URLSearchParams(new FormData(form));
                reloadGrid(form.action + '?' + params.toString());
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
                    if (typing && target.blur) target.blur();
                    if (quickCustomer && !quickCustomer.classList.contains('hidden')) {
                        quickCustomer.classList.add('hidden');
                    }
                    closeCart();
                    return;
                }
            });

            // Restaurant order flow: ask order type when the first product is added,
            // ask a table only for Dine-in, then remember the choice for the whole order.
            @if ($restaurantFlow)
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
                    if (form) {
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
                    }
                    await applyOrderDetails();
                    if (form) {
                        await submitCartForm(form);
                    } else {
                        await refreshCart();
                    }
                }

                function resetOrderState() {
                    state.chosenType = '';
                    state.tableId = '';
                    state.tableName = '';
                    state.phone = '';
                    state.address = '';
                    state.charge = 0;
                }

                document.addEventListener('click', function (e) {
                    const addBtn = e.target.closest('.pos-add-form button[type="submit"]');
                    if (addBtn) {
                        const form = addBtn.closest('form');
                        if (!form) return;
                        if (!cartIsEmpty()) {
                            // The order already has items: add directly with the remembered order type.
                            const typeInput = form.querySelector('[data-order-type-input]');
                            if (typeInput && state.chosenType !== '') typeInput.value = state.chosenType;
                            return;
                        }
                        // First product of a new order: always ask the order type.
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        resetOrderState();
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
                    const skip = e.target.closest('[data-table-skip]');
                    if (skip) {
                        state.tableId = '';
                        state.tableName = '';
                        hideModal(tableModal);
                        submitPending();
                        return;
                    }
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

                // A held order or an emptied cart starts fresh: ask the order type again.
                document.addEventListener('pos:order-reset', resetOrderState);
                document.addEventListener('pos:cart-empty', resetOrderState);

                // Escape closes the popup without touching the cart.
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') {
                        pendingForm = null;
                        closeAll();
                    }
                });
            })();
            @endif
        })();
    </script>
    @endpush
@endsection
