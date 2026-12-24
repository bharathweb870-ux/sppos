@extends('layouts.app')
@section('title', 'Variants - '.$business->name)
@section('content')
<div class="mb-6 flex items-center justify-between">
    <h1 class="text-2xl font-semibold text-slate-900">Product variants (size / color)</h1>
    @if ($tenantContext->hasPermission('clothing.manage'))
        <a href="{{ route('variants.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Add variant</a>
        <a href="{{ route('variants.generate') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Generate variants</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3 text-left">Product</th><th class="px-4 py-3 text-left">Size</th><th class="px-4 py-3 text-left">Color</th><th class="px-4 py-3 text-left">SKU</th><th class="px-4 py-3 text-right">Stock</th><th class="px-4 py-3 text-right">Price adj.</th><th class="px-4 py-3"></th></tr></thead>
<tbody class="divide-y divide-slate-100">
@foreach ($variants as $v)
<tr><td class="px-4 py-3">{{ $v->product?->name }}</td><td class="px-4 py-3">{{ $v->size }}</td><td class="px-4 py-3">{{ $v->color }}</td><td class="px-4 py-3">{{ $v->sku }}</td><td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float)$v->stock_quantity,3),'0'),'.') }}</td><td class="px-4 py-3 text-right">{{ number_format((float)$v->price_adjustment,2) }}</td><td class="px-4 py-3 text-right">@if($tenantContext->hasPermission('clothing.manage'))<form method="POST" action="{{ route('variants.destroy',$v) }}" class="inline">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Delete</button></form>@endif</td></tr>
@endforeach
</tbody></table></div>
<div class="mt-4">{{ $variants->links() }}</div>
@endsection