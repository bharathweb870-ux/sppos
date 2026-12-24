@extends('layouts.app')

@section('title', 'Transfer '.$transfer->transfer_number.' - '.$business->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('transfers.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All stock transfers</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $transfer->transfer_number }}</h1>
        <p class="mt-1 text-sm text-slate-500">
            {{ $transfer->fromBranch?->name }} &rarr; {{ $transfer->toBranch?->name }} &middot; {{ $transfer->transferred_at?->format('Y-m-d H:i') }} &middot; {{ $transfer->user?->name }}
        </p>
    </div>

    <div class="max-w-3xl space-y-4">
        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Product</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3 text-right">Quantity</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($transfer->items as $item)
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-900">{{ $item->product_name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $item->sku }}</td>
                            <td class="px-4 py-3 text-right text-slate-700">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unit }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($transfer->note)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm text-slate-600 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Note</p>
                <p class="mt-1">{{ $transfer->note }}</p>
            </div>
        @endif

        <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm text-slate-600 shadow-sm">
            <p>Stock left {{ $transfer->fromBranch?->name }} and arrived at {{ $transfer->toBranch?->name }}. You can see both movements in the <a href="{{ route('inventory.movements') }}" class="font-medium text-slate-900 hover:underline">stock history</a>.</p>
        </div>
    </div>
@endsection
