@extends('layouts.app')
@section('title', 'Import products - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All products</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Import products from CSV</h1>
    <p class="mt-1 text-sm text-slate-500">Upload a CSV file, review the validation preview, then confirm the import. Existing SKUs are updated instead of duplicated.</p>
</div>
<div class="grid max-w-3xl gap-5">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">1. Download the template</h2>
        <p class="mt-1 text-sm text-slate-500">Required columns: name and selling_price. Columns: {{ implode(', ', $headers) }}.</p>
        <a href="{{ route('products.import.template') }}" class="mt-3 inline-block rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Download CSV template</a>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">2. Upload your CSV</h2>
        <form method="POST" action="{{ route('products.import.preview') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-[240px] flex-1">
                <label for="file" class="block text-sm font-medium text-slate-700">CSV file</label>
                <input id="file" name="file" type="file" accept=".csv,text/csv,text/plain" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Preview import</button>
        </form>
    </section>
</div>
@endsection
