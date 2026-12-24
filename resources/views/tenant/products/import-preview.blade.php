@extends('layouts.app')
@section('title', 'Import preview - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('products.import') }}" class="text-sm text-slate-500 hover:underline">&larr; Upload another file</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Import preview: {{ $filename }}</h1>
    <p class="mt-1 text-sm text-slate-500">{{ $summary['create'] }} to create, {{ $summary['update'] }} to update, {{ $summary['error'] }} with errors. Invalid rows are not imported.</p>
</div>

<form method="POST" action="{{ route('products.import.confirm') }}" class="mb-4">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" @disabled($summary['create'] + $summary['update'] === 0)>Confirm import</button>
    <a href="{{ route('products.import') }}" class="ml-2 text-sm text-slate-500 hover:underline">Cancel</a>
</form>

<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Line</th><th class="px-4 py-3">Action</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">SKU</th><th class="px-4 py-3">Barcode</th><th class="px-4 py-3 text-right">Price</th><th class="px-4 py-3">Validation errors</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($rows as $row)
                <tr class="{{ $row['action'] === 'error' ? 'bg-red-50' : '' }}">
                    <td class="px-4 py-3 text-slate-600">{{ $row['line'] }}</td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $row['action'] === 'create' ? 'bg-emerald-50 text-emerald-700' : ($row['action'] === 'update' ? 'bg-amber-50 text-amber-700' : 'bg-red-100 text-red-700') }}">{{ ucfirst($row['action']) }}</span>
                    </td>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $row['data']['name'] }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $row['data']['sku'] ?: 'auto' }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $row['data']['barcode'] ?: '-' }}</td>
                    <td class="px-4 py-3 text-right">{{ $row['data']['selling_price'] }}</td>
                    <td class="px-4 py-3 text-red-700">
                        @forelse ($row['errors'] as $error)
                            <div>{{ $error }}</div>
                        @empty
                            -
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
