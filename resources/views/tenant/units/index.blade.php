@extends('layouts.app')
@section('title', 'Units - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Products</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Units of measure</h1>
        <p class="mt-1 text-sm text-slate-500">Global units are shared. Add your own units with a conversion factor to the base unit.</p>
    </div>
    @if ($canManage)
        <a href="{{ route('units.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add unit</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Unit</th><th class="px-4 py-3">Abbreviation</th><th class="px-4 py-3">Category</th><th class="px-4 py-3 text-right">Factor to base</th><th class="px-4 py-3">Scope</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($units as $unit)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $unit->name }} @if ($unit->is_base)<span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600">Base</span>@endif</td>
                    <td class="px-4 py-3 text-slate-600">{{ $unit->abbreviation }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $unit->category }}</td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ rtrim(rtrim(number_format((float) $unit->conversion_factor, 6), '0'), '.') }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $unit->business_id === null ? 'Global' : 'Business' }}</td>
                    <td class="px-4 py-3 text-right">
                        @if ($canManage && $unit->business_id !== null)
                            <a href="{{ route('units.edit', $unit) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No units yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
