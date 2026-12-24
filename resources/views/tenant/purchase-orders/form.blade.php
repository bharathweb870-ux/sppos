@extends('layouts.app')

@section('title', ($order ? 'Edit purchase order '.$order->po_number : 'New purchase order').' - '.$business->name)

@section('content')
    @php
        $rows = old('items');
        if ($rows === null) {
            $rows = $order
                ? $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'quantity' => rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.'),
                    'unit_cost' => number_format((float) $item->unit_cost, 2, '.', ''),
                ])->all()
                : [];
        }
        if ($rows === []) {
            $rows = [['product_id' => '', 'quantity' => '1', 'unit_cost' => '']];
        }
        $rows = array_values($rows);
        $nextIndex = count($rows);
    @endphp

    <div class="mb-6">
        <a href="{{ $order ? route('purchase-orders.show', $order) : route('purchase-orders.index') }}" class="text-sm text-slate-500 hover:underline">&larr; {{ $order ? 'Back to purchase order' : 'All purchase orders' }}</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $order ? 'Edit purchase order '.$order->po_number : 'New purchase order' }}</h1>
        <p class="mt-1 text-sm text-slate-500">Save the order as a draft. Receive it when the goods arrive to add the stock.</p>
    </div>

    <form method="POST" action="{{ $order ? route('purchase-orders.update', $order) : route('purchase-orders.store') }}"
          class="max-w-4xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($order)
            @method('PUT')
        @endif

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="branch_id" class="block text-sm font-medium text-slate-700">Receive into branch</label>
                @if ($order)
                    <p class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $order->branch?->name }}</p>
                @else
                    <select id="branch_id" name="branch_id" required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) old('branch_id') === (string) $branch->id)>{{ $branch->name }}{{ $branch->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div>
                <label for="supplier_id" class="block text-sm font-medium text-slate-700">Supplier</label>
                <select id="supplier_id" name="supplier_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    <option value="">No supplier</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $order?->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="note" class="block text-sm font-medium text-slate-700">Note (optional)</label>
                <input id="note" name="note" type="text" maxlength="500" value="{{ old('note', $order?->note) }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-900">Items</h2>
                <button type="button" id="add-po-row" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">Add item row</button>
            </div>
            <div class="mt-2 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Product</th>
                            <th class="px-3 py-2 w-32">Quantity</th>
                            <th class="px-3 py-2 w-40">Unit cost ({{ $business->currency }})</th>
                            <th class="px-3 py-2 w-16"></th>
                        </tr>
                    </thead>
                    <tbody id="po-items" class="divide-y divide-slate-100">
                        @foreach ($rows as $index => $row)
                            <tr class="po-row">
                                <td class="px-3 py-2">
                                    <select name="items[{{ $index }}][product_id]" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm focus:border-slate-900 focus:outline-none">
                                        <option value="">Select a product</option>
                                        @foreach ($products as $product)
                                            <option value="{{ $product->id }}" @selected((string) ($row['product_id'] ?? '') === (string) $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <input name="items[{{ $index }}][quantity]" type="number" step="0.001" min="0.001" value="{{ $row['quantity'] ?? '' }}"
                                           class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-right text-sm focus:border-slate-900 focus:outline-none">
                                </td>
                                <td class="px-3 py-2">
                                    <input name="items[{{ $index }}][unit_cost]" type="number" step="0.01" min="0" value="{{ $row['unit_cost'] ?? '' }}"
                                           class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-right text-sm focus:border-slate-900 focus:outline-none">
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <button type="button" class="remove-po-row text-xs font-medium text-red-600 hover:underline">Remove</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                {{ $order ? 'Save purchase order' : 'Save draft purchase order' }}
            </button>
        </div>
    </form>

    <template id="po-row-template">
        <tr class="po-row">
            <td class="px-3 py-2">
                <select name="items[__INDEX__][product_id]" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm focus:border-slate-900 focus:outline-none">
                    <option value="">Select a product</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sku }})</option>
                    @endforeach
                </select>
            </td>
            <td class="px-3 py-2">
                <input name="items[__INDEX__][quantity]" type="number" step="0.001" min="0.001" value="1"
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-right text-sm focus:border-slate-900 focus:outline-none">
            </td>
            <td class="px-3 py-2">
                <input name="items[__INDEX__][unit_cost]" type="number" step="0.01" min="0" value=""
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-right text-sm focus:border-slate-900 focus:outline-none">
            </td>
            <td class="px-3 py-2 text-right">
                <button type="button" class="remove-po-row text-xs font-medium text-red-600 hover:underline">Remove</button>
            </td>
        </tr>
    </template>
@endsection

@push('scripts')
    <script>
        (function () {
            let nextIndex = {{ $nextIndex }};
            const body = document.getElementById('po-items');
            const template = document.getElementById('po-row-template');

            document.getElementById('add-po-row')?.addEventListener('click', function () {
                const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
                const wrapper = document.createElement('tbody');
                wrapper.innerHTML = html.trim();
                body.appendChild(wrapper.firstElementChild);
            });

            body?.addEventListener('click', function (event) {
                if (!event.target.classList.contains('remove-po-row')) {
                    return;
                }
                const rows = body.querySelectorAll('.po-row');
                if (rows.length > 1) {
                    event.target.closest('.po-row').remove();
                }
            });
        })();
    </script>
@endpush
