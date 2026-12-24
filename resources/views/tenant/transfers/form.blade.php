@extends('layouts.app')

@section('title', 'New stock transfer - '.$business->name)

@section('content')
    @php
        $rows = old('items');
        if ($rows === null || $rows === []) {
            $rows = [['product_id' => '', 'quantity' => '1']];
        }
        $rows = array_values($rows);
        $nextIndex = count($rows);
    @endphp

    <div class="mb-6">
        <a href="{{ route('transfers.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All stock transfers</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">New stock transfer</h1>
        <p class="mt-1 text-sm text-slate-500">The transfer is saved at once and changes stock in both branches.</p>
    </div>

    <form method="POST" action="{{ route('transfers.store') }}"
          class="max-w-4xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
          data-confirm="Save this stock transfer and move the stock now?">
        @csrf

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="from_branch_id" class="block text-sm font-medium text-slate-700">From branch</label>
                <select id="from_branch_id" name="from_branch_id" required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) old('from_branch_id') === (string) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="to_branch_id" class="block text-sm font-medium text-slate-700">To branch</label>
                <select id="to_branch_id" name="to_branch_id" required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) old('to_branch_id') === (string) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="note" class="block text-sm font-medium text-slate-700">Note (optional)</label>
                <input id="note" name="note" type="text" maxlength="500" value="{{ old('note') }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-900">Products to transfer</h2>
                <button type="button" id="add-transfer-row" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">Add product row</button>
            </div>
            <div class="mt-2 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Product</th>
                            <th class="px-3 py-2 w-32">Quantity</th>
                            <th class="px-3 py-2 w-16"></th>
                        </tr>
                    </thead>
                    <tbody id="transfer-items" class="divide-y divide-slate-100">
                        @foreach ($rows as $index => $row)
                            <tr class="transfer-row">
                                <td class="px-3 py-2">
                                    <select name="items[{{ $index }}][product_id]" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm focus:border-slate-900 focus:outline-none">
                                        <option value="">Select a product</option>
                                        @foreach ($products as $product)
                                            <option value="{{ $product->id }}" @selected((string) ($row['product_id'] ?? '') === (string) $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <input name="items[{{ $index }}][quantity]" type="number" step="0.001" min="0.001" value="{{ $row['quantity'] ?? '1' }}"
                                           class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-right text-sm focus:border-slate-900 focus:outline-none">
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <button type="button" class="remove-transfer-row text-xs font-medium text-red-600 hover:underline">Remove</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save stock transfer</button>
        </div>
    </form>

    <template id="transfer-row-template">
        <tr class="transfer-row">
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
            <td class="px-3 py-2 text-right">
                <button type="button" class="remove-transfer-row text-xs font-medium text-red-600 hover:underline">Remove</button>
            </td>
        </tr>
    </template>
@endsection

@push('scripts')
    <script>
        (function () {
            let nextIndex = {{ $nextIndex }};
            const body = document.getElementById('transfer-items');
            const template = document.getElementById('transfer-row-template');

            document.getElementById('add-transfer-row')?.addEventListener('click', function () {
                const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
                const wrapper = document.createElement('tbody');
                wrapper.innerHTML = html.trim();
                body.appendChild(wrapper.firstElementChild);
            });

            body?.addEventListener('click', function (event) {
                if (!event.target.classList.contains('remove-transfer-row')) {
                    return;
                }
                const rows = body.querySelectorAll('.transfer-row');
                if (rows.length > 1) {
                    event.target.closest('.transfer-row').remove();
                }
            });
        })();
    </script>
@endpush
