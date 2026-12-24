@extends('layouts.app')

@section('title', 'Products - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Products</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $products->total() }} products in this business.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('categories.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Categories</a>
            <a href="{{ route('brands.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Brands</a>
            <a href="{{ route('attributes.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Attributes</a>
            <a href="{{ route('units.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Units</a>
            <a href="{{ route('price-lists.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Price lists</a>
            <a href="{{ route('recipes.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Recipes</a>
            @if ($tenantContext->hasPermission('products.export'))
                <a href="{{ route('products.export') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Export CSV</a>
            @endif
            @if ($tenantContext->hasPermission('products.create'))
                <a href="{{ route('products.import') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Import CSV</a>
                <a href="{{ route('products.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add product</a>
            @endif
        </div>
    </div>

    @if ($tenantContext->hasPermission('products.create') && ! $entitlements->canAddProduct($business))
        <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Your current plan does not allow more products. Upgrade your plan to add more.
        </div>
    @endif

    <form method="GET" action="{{ route('products.index') }}" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4 lg:grid-cols-4">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search name, SKU or barcode"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        <select name="category_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        <select name="brand_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All brands</option>
            @foreach ($brands as $brand)
                <option value="{{ $brand->id }}" @selected((string) $filters['brand_id'] === (string) $brand->id)>{{ $brand->name }}</option>
            @endforeach
        </select>
        <select name="product_type" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="all" @selected($filters['product_type'] === 'all')>All product types</option>
            @foreach ($productTypes as $value => $label)
                <option value="{{ $value }}" @selected($filters['product_type'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="stock_status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="all" @selected($filters['stock_status'] === 'all')>All stock levels</option>
            <option value="in_stock" @selected($filters['stock_status'] === 'in_stock')>In stock</option>
            <option value="low_stock" @selected($filters['stock_status'] === 'low_stock')>Low stock</option>
            <option value="out_of_stock" @selected($filters['stock_status'] === 'out_of_stock')>Out of stock</option>
        </select>
        <select name="business_type_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All business types</option>
            @foreach ($businessTypes as $businessType)
                <option value="{{ $businessType->id }}" @selected((string) $filters['business_type_id'] === (string) $businessType->id)>{{ $businessType->name }}</option>
            @endforeach
        </select>
        <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="all" @selected($filters['status'] === 'all')>All statuses</option>
            <option value="active" @selected($filters['status'] === 'active')>Active</option>
            <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
        </select>
        <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('products.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">SKU</th>
                    <th class="px-4 py-3">Barcode</th>
                    <th class="px-4 py-3">Category</th>
                    <th class="px-4 py-3">Brand</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3 text-right">Price ({{ $business->currency }})</th>
                    <th class="px-4 py-3 text-right">Tax %</th>
                    <th class="px-4 py-3 text-right">Alert at</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($products as $product)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $product->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $product->sku }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $product->barcode ?: '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $product->category?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $product->brand?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $productTypes[$product->product_type] ?? $product->product_type }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $product->selling_price, 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $product->tax_rate, 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ (float) $product->low_stock_threshold > 0 ? rtrim(rtrim(number_format((float) $product->low_stock_threshold, 3), '0'), '.') : '-' }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $product->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                {{ $product->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if ($tenantContext->hasPermission('products.edit'))
                                <a href="{{ route('products.edit', $product) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="px-4 py-8 text-center text-slate-500">No products yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $products->links() }}</div>
@endsection
