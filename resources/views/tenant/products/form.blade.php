@extends('layouts.app')

@section('title', ($product ? 'Edit product' : 'Add product').' - '.$business->name)

@section('content')
    @php
        $slug = $businessType?->slug;
        $features = $profile['features'] ?? [];
        $nameLabel = match (true) {
            in_array($slug, ['restaurant', 'cafe', 'fast-food-takeaway', 'food-truck', 'bakery', 'ice-cream-juice-shop'], true) => 'Food / item name',
            $slug === 'catering-business' => 'Package name',
            in_array($slug, ['service-business', 'salon-beauty', 'spa-wellness', 'automobile-service-garage', 'laundry-dry-cleaning', 'computer-mobile-repair', 'printing-copy-shop', 'photography-studio', 'cleaning-services'], true) => 'Service name',
            $slug === 'equipment-rental' => 'Equipment name',
            default => 'Product name',
        };
        $categoryLabel = 'Category';
    @endphp
    <div class="mb-6">
        <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All products</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $product ? 'Edit product: '.$product->name : 'Add product' }}</h1>
        @if ($profile['label'] ?? false)
            <p class="mt-1 text-sm text-slate-500">Industry profile: {{ $profile['label'] }} &middot; Suggested product type: {{ $productTypes[$profile['default_product_type'] ?? 'standard'] ?? 'Standard product' }}</p>
        @endif
    </div>

    <form method="POST" action="{{ $product ? route('products.update', $product) : route('products.store') }}"
          enctype="multipart/form-data"
          class="grid max-w-5xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @if ($product)
            @method('PUT')
        @endif

        <h2 class="text-base font-semibold text-slate-900 sm:col-span-2">Basic information</h2>
        <div class="sm:col-span-2">
            <label for="name" class="block text-sm font-medium text-slate-700">{{ $nameLabel }}</label>
            <input id="name" name="name" type="text" required value="{{ old('name', $product?->name) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div>
            <label for="category_id" class="block text-sm font-medium text-slate-700">{{ $categoryLabel }}</label>
            <select id="category_id" name="category_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                <option value="">No category</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $product?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="selling_price" class="block text-sm font-medium text-slate-700">Selling price ({{ $business->currency }})</label>
            <input id="selling_price" name="selling_price" type="number" step="0.01" min="0" required
                   value="{{ old('selling_price', $product?->selling_price ?? '0.00') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div class="sm:col-span-2">
            <label for="image" class="block text-sm font-medium text-slate-700">Product image</label>
            <div class="mt-1 flex items-center gap-3">
                @if ($product?->image_path)
                    <img src="{{ route('products.image', $product) }}?v={{ md5($product->image_path) }}" alt="{{ $product->name }}"
                         class="h-16 w-16 rounded-lg border border-slate-200 object-cover" onerror="this.style.display='none'">
                @endif
                <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
            <p class="mt-1 text-xs text-slate-500">JPG, PNG or WebP, up to 2 MB. Shown on the POS product card.</p>
        </div>
        <div class="sm:col-span-2">
            <label for="description" class="block text-sm font-medium text-slate-700">Description</label>
            <textarea id="description" name="description" rows="3"
                      class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">{{ old('description', $product?->description) }}</textarea>
        </div>

        <details class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50 p-4" open="{{ $errors->any() ? 'open' : '' }}">
            <summary class="cursor-pointer text-sm font-semibold text-slate-900">⚙️ Advanced Options – View more</summary>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="sku" class="block text-sm font-medium text-slate-700">SKU</label>
                    <input id="sku" name="sku" type="text" value="{{ old('sku', $product?->sku) }}" placeholder="Leave blank to auto-generate"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                @if ($features['barcode'] ?? false)
                <div>
                    <label for="barcode" class="block text-sm font-medium text-slate-700">Barcode</label>
                    <input id="barcode" name="barcode" type="text" value="{{ old('barcode', $product?->barcode) }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                @endif
                <div>
                    <label for="brand_id" class="block text-sm font-medium text-slate-700">Brand</label>
                    <select id="brand_id" name="brand_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">No brand</option>
                        @foreach ($brands as $brand)
                            <option value="{{ $brand->id }}" @selected((string) old('brand_id', $product?->brand_id) === (string) $brand->id)>{{ $brand->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="supplier_id" class="block text-sm font-medium text-slate-700">Default supplier</label>
                    <select id="supplier_id" name="supplier_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">No supplier</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $product?->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                @php($selectedType = old('product_type', $product?->product_type ?? ($profile['default_product_type'] ?? 'standard')))
                <div>
                    <label for="product_type" class="block text-sm font-medium text-slate-700">Product type</label>
                    <select id="product_type" name="product_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        @foreach ($productTypes as $value => $label)
                            <option value="{{ $value }}" @selected($selectedType === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <span class="block text-sm font-medium text-slate-700">Business type</span>
                    <p class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $businessType?->name ?? 'Not set' }}</p>
                </div>
                @if ($features['warranty'] ?? false)
                <div>
                    <label for="warranty_months" class="block text-sm font-medium text-slate-700">Warranty (months)</label>
                    <input id="warranty_months" name="warranty_months" type="number" min="0" max="120" value="{{ old('warranty_months', $product?->warranty_months) }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                @endif

                <h3 class="text-sm font-semibold text-slate-800 sm:col-span-2">Pricing &amp; tax (advanced)</h3>
                <div>
                    <label for="cost_price" class="block text-sm font-medium text-slate-700">Cost price ({{ $business->currency }})</label>
                    <input id="cost_price" name="cost_price" type="number" step="0.01" min="0"
                           value="{{ old('cost_price', $product?->cost_price ?? '0.00') }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                @if ($features['wholesale'] ?? false)
                <div>
                    <label for="wholesale_price" class="block text-sm font-medium text-slate-700">Wholesale price ({{ $business->currency }})</label>
                    <input id="wholesale_price" name="wholesale_price" type="number" step="0.01" min="0"
                           value="{{ old('wholesale_price', $product?->wholesale_price) }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                @endif
                <div>
                    <label for="min_selling_price" class="block text-sm font-medium text-slate-700">Minimum selling price ({{ $business->currency }})</label>
                    <input id="min_selling_price" name="min_selling_price" type="number" step="0.01" min="0"
                           value="{{ old('min_selling_price', $product?->min_selling_price) }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div>
                    <label for="tax_rate" class="block text-sm font-medium text-slate-700">Tax rate (%)</label>
                    <input id="tax_rate" name="tax_rate" type="number" step="0.01" min="0" max="100"
                           value="{{ old('tax_rate', $product?->tax_rate ?? $settings?->default_tax_rate ?? '0.00') }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="grid gap-2 text-sm text-slate-700">
                    <label class="flex items-center gap-2"><input type="hidden" name="is_discount_eligible" value="0"><input type="checkbox" name="is_discount_eligible" value="1" @checked(old('is_discount_eligible', $product?->is_discount_eligible ?? true)) class="rounded border-slate-300"> Discounts are allowed</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_tax_exempt" value="1" @checked(old('is_tax_exempt', $product?->is_tax_exempt ?? false)) class="rounded border-slate-300"> Tax exempt</label>
                </div>
                <div>
                    <label for="low_stock_threshold" class="block text-sm font-medium text-slate-700">Low stock alert level</label>
                    <input id="low_stock_threshold" name="low_stock_threshold" type="number" step="0.001" min="0"
                           value="{{ old('low_stock_threshold', $product?->low_stock_threshold ?? '0') }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div>
                    <label for="max_stock" class="block text-sm font-medium text-slate-700">Maximum stock level</label>
                    <input id="max_stock" name="max_stock" type="number" step="0.001" min="0"
                           value="{{ old('max_stock', $product?->max_stock) }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product?->is_active ?? true)) class="rounded border-slate-300">
                        Product is active and can be sold
                    </label>
                </div>
                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="track_stock" value="0">
                        <input id="track_stock" type="checkbox" name="track_stock" value="1" @checked(old('track_stock', $product?->track_stock ?? (! in_array($selectedType, ['service', 'prepared_food'], true) && empty($profile['features']['non_stock'])))) class="rounded border-slate-300">
                        Track stock for this product
                    </label>
                </div>

                <h3 class="text-sm font-semibold text-slate-800 sm:col-span-2">Units</h3>
                <div>
                    <label for="unit" class="block text-sm font-medium text-slate-700">Unit label</label>
                    <input id="unit" name="unit" type="text" value="{{ old('unit', $product?->unit ?? 'pcs') }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div>
                    <label for="unit_id" class="block text-sm font-medium text-slate-700">Base unit</label>
                    <select id="unit_id" name="unit_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">Use unit label</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" @selected((string) old('unit_id', $product?->unit_id) === (string) $unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="purchase_unit_id" class="block text-sm font-medium text-slate-700">Purchase unit</label>
                    <select id="purchase_unit_id" name="purchase_unit_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">Same as base</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" @selected((string) old('purchase_unit_id', $product?->purchase_unit_id) === (string) $unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="selling_unit_id" class="block text-sm font-medium text-slate-700">Selling unit</label>
                    <select id="selling_unit_id" name="selling_unit_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">Same as base</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" @selected((string) old('selling_unit_id', $product?->selling_unit_id) === (string) $unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                        @endforeach
                    </select>
                </div>
                @if ($features['unit_conversion'] ?? false)
                <div class="sm:col-span-2">
                    <h3 class="text-sm font-semibold text-slate-800">Product unit conversions</h3>
                    <p class="mt-1 text-xs text-slate-500">Example: carton with conversion factor 12 means 1 carton = 12 base units.</p>
                    <div class="mt-2 grid gap-2">
                        @php($puRows = old('product_units', $productUnits->map(fn ($pu) => ['unit_id' => $pu->unit_id, 'conversion_factor' => $pu->conversion_factor, 'is_purchase' => $pu->is_purchase, 'is_selling' => $pu->is_selling])->all()))
                        @for ($i = 0; $i < max(3, count($puRows) + 1); $i++)
                            @php($pu = $puRows[$i] ?? [])
                            <div class="grid gap-2 sm:grid-cols-4">
                                <select name="product_units[{{ $i }}][unit_id]" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    <option value="">Select unit</option>
                                    @foreach ($units as $unit)
                                        <option value="{{ $unit->id }}" @selected((int) ($pu['unit_id'] ?? 0) === $unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                                    @endforeach
                                </select>
                                <input name="product_units[{{ $i }}][conversion_factor]" type="number" step="0.000001" min="0.000001" value="{{ $pu['conversion_factor'] ?? '' }}" placeholder="Factor to base" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <label class="flex items-center gap-2 text-xs text-slate-700"><input type="checkbox" name="product_units[{{ $i }}][is_purchase]" value="1" @checked(! empty($pu['is_purchase'])) class="rounded border-slate-300"> Purchase unit</label>
                                <label class="flex items-center gap-2 text-xs text-slate-700"><input type="checkbox" name="product_units[{{ $i }}][is_selling]" value="1" @checked(! empty($pu['is_selling'])) class="rounded border-slate-300"> Selling unit</label>
                            </div>
                        @endfor
                    </div>
                </div>
                @endif

                @if ($attributeDefinitions->isNotEmpty())
                    <h3 class="text-sm font-semibold text-slate-800 sm:col-span-2">Product attributes</h3>
                    <div class="grid gap-3 sm:col-span-2 sm:grid-cols-2">
                        @foreach ($attributeDefinitions as $definition)
                            <div>
                                <label class="block text-sm font-medium text-slate-700">{{ $definition->name }} @if ($definition->business_id === null)<span class="text-xs text-slate-400">(shared)</span>@endif</label>
                                @if ($definition->options)
                                    <select name="attributes[{{ $definition->id }}]" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                        <option value="">Not set</option>
                                        @foreach ($definition->options as $option)
                                            <option value="{{ $option }}" @selected((string) old('attributes.'.$definition->id, $attributeValues[$definition->id] ?? '') === (string) $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input name="attributes[{{ $definition->id }}]" type="text" value="{{ old('attributes.'.$definition->id, $attributeValues[$definition->id] ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if (($features['recipes'] ?? false) || $selectedType === 'prepared_food' || ($product?->product_type ?? '') === 'prepared_food')
                    <h3 class="text-sm font-semibold text-slate-800 sm:col-span-2">Recipe</h3>
                    <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700">
                        @if ($product)
                            @if ($recipe)
                                <p>Linked recipe: <span class="font-medium">{{ $recipe->name ?: 'Recipe for '.$product->name }}</span> ({{ $recipe->items_count }} ingredients)</p>
                                <p class="mt-1 text-xs text-slate-500">Prepared Food uses this recipe. Raw ingredient stock is deducted when the product is sold or the kitchen order is served.</p>
                                @if ($tenantContext->hasPermission('recipes.manage'))
                                    <a href="{{ route('recipes.edit', $recipe) }}" class="mt-2 inline-block font-medium text-slate-900 underline">Edit recipe</a>
                                @endif
                            @else
                                <p>No recipe linked yet. Link this product to a recipe with raw ingredients.</p>
                                @if ($tenantContext->hasPermission('recipes.manage'))
                                    <a href="{{ route('recipes.create', ['product_id' => $product->id]) }}" class="mt-2 inline-block font-medium text-slate-900 underline">Add recipe</a>
                                @endif
                            @endif
                        @else
                            <p>After saving this product, open it again to add a recipe with raw ingredients.</p>
                        @endif
                    </div>
                @endif

                @if (($profile['default_product_type'] ?? 'standard') === 'bundle' || ($product?->product_type ?? '') === 'bundle' || in_array($selectedType, ['bundle'], true))
                    <h3 class="text-sm font-semibold text-slate-800 sm:col-span-2">Bundle components</h3>
                    <div class="grid gap-2 sm:col-span-2">
                        @php($bRows = old('bundles', $bundles->map(fn ($b) => ['component_product_id' => $b->component_product_id, 'quantity' => $b->quantity])->all()))
                        @for ($i = 0; $i < max(2, count($bRows) + 1); $i++)
                            @php($b = $bRows[$i] ?? [])
                            <div class="grid gap-2 sm:grid-cols-2">
                                <select name="bundles[{{ $i }}][component_product_id]" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    <option value="">Select component product</option>
                                    @foreach ($otherProducts as $other)
                                        <option value="{{ $other->id }}" @selected((int) ($b['component_product_id'] ?? 0) === $other->id)>{{ $other->name }} ({{ $other->sku }})</option>
                                    @endforeach
                                </select>
                                <input name="bundles[{{ $i }}][quantity]" type="number" step="0.001" min="0.001" value="{{ $b['quantity'] ?? '' }}" placeholder="Quantity" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            </div>
                        @endfor
                    </div>
                @endif
            </div>
        </details>

        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                {{ $product ? 'Save product' : 'Add product' }}
            </button>
        </div>
    </form>

    @if ($product)
        <section class="mt-6 max-w-5xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold text-slate-900">Stock by branch</h2>
            <p class="mt-1 text-sm text-slate-500">Checkout deducts stock from the branch where the sale is made.</p>

            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Branch</th>
                            <th class="px-3 py-2 text-right">In stock</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($branches as $branch)
                            <tr>
                                <td class="px-3 py-2 text-slate-700">{{ $branch->name }} <span class="text-xs text-slate-400">({{ $branch->code }})</span></td>
                                <td class="px-3 py-2 text-right font-medium text-slate-900">
                                    {{ rtrim(rtrim(number_format((float) optional($balances->get($branch->id))->quantity, 3), '0'), '.') }} {{ $product->unit }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="px-3 py-4 text-center text-slate-500">No branches are available to you.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($canAdjust && $branches->isNotEmpty())
                <form method="POST" action="{{ route('products.stock', $product) }}" class="mt-5 grid gap-3 border-t border-slate-100 pt-5 sm:grid-cols-5">
                    @csrf
                    <div>
                        <label for="stock_branch_id" class="block text-xs font-medium text-slate-600">Branch</label>
                        <select id="stock_branch_id" name="branch_id" required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="stock_quantity" class="block text-xs font-medium text-slate-600">Quantity to add</label>
                        <input id="stock_quantity" name="quantity" type="number" step="0.001" min="0.001" required value="{{ old('quantity') }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <div>
                        <label for="stock_movement_type" class="block text-xs font-medium text-slate-600">Stock type</label>
                        <select id="stock_movement_type" name="movement_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="opening_stock" @selected(old('movement_type') === 'opening_stock')>Opening stock</option>
                            <option value="adjustment" @selected(old('movement_type', 'adjustment') === 'adjustment')>Stock adjustment</option>
                        </select>
                    </div>
                    <div>
                        <label for="stock_reason" class="block text-xs font-medium text-slate-600">Note (optional)</label>
                        <input id="stock_reason" name="reason" type="text" value="{{ old('reason') }}" placeholder="Opening stock"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" class="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add stock</button>
                    </div>
                </form>
            @elseif (! $canAdjust)
                <p class="mt-4 text-xs text-slate-500">You need the "Adjust stock" permission to change stock.</p>
            @endif
        </section>

        <div class="mt-4 flex flex-wrap gap-3 text-sm">
            @if ($tenantContext->hasPermission('clothing.view'))
                <a href="{{ route('variants.index') }}" class="text-slate-600 hover:underline">Open variants</a>
            @endif
            @if ($tenantContext->hasPermission('grocery.view'))
                <a href="{{ route('batches.index') }}" class="text-slate-600 hover:underline">Batches</a>
            @endif
            @if ($tenantContext->hasPermission('mobile_shop.view'))
                <a href="{{ route('serials.index') }}" class="text-slate-600 hover:underline">Serials</a>
            @endif
            @if ($tenantContext->hasPermission('recipes.view'))
                <a href="{{ route('recipes.index') }}" class="text-slate-600 hover:underline">Recipes</a>
            @endif
        </div>

        @if ($tenantContext->hasPermission('products.delete'))
            <div class="mt-6 max-w-5xl rounded-2xl border border-red-200 bg-red-50 p-5">
                <h2 class="text-sm font-semibold text-red-900">Delete this product</h2>
                <p class="mt-1 text-sm text-red-800">Products with sales or stock history cannot be deleted. Set them inactive instead.</p>
                <form method="POST" action="{{ route('products.destroy', $product) }}" class="mt-3"
                      data-confirm="Delete product {{ $product->name }}? This cannot be undone.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete product</button>
                </form>
            </div>
        @endif
    @else
        <p class="mt-4 max-w-3xl text-sm text-slate-500">After you save the product, open it again to add stock for a branch.</p>
    @endif

    <script>
        (function () {
            var type = document.getElementById('product_type');
            var track = document.getElementById('track_stock');
            if (!type || !track) return;
            type.addEventListener('change', function () {
                if (type.value === 'prepared_food') {
                    track.checked = false;
                }
            });
        })();
    </script>
@endsection