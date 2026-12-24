@extends('layouts.admin')
@section('title', 'Industry configuration')
@section('heading', 'Industry product & inventory configuration')
@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-semibold text-slate-900">Industry configuration</h1>
    <p class="mt-1 text-sm text-slate-500">Product and inventory profile for all business types, plus module compatibility. Module compatibility overrides stored in the database take priority over config defaults. Tenants are never shown another tenant's data.</p>
    <p class="mt-1 text-xs text-slate-400">{{ $types->count() }} business types &middot; {{ $compatCount }} compatibility override rows</p>
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Business type</th><th class="px-4 py-3">Profile</th><th class="px-4 py-3">Default product type</th><th class="px-4 py-3">Attributes</th><th class="px-4 py-3">Modules</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($types as $type)
                @php($profile = $profiles->forType($type))
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $type->name }}<div class="text-xs text-slate-500">{{ $type->slug }}</div></td>
                    <td class="px-4 py-3 text-slate-600">{{ $profile['label'] }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ ucfirst(str_replace('_', ' ', $profile['default_product_type'])) }}</td>
                    <td class="px-4 py-3 text-xs text-slate-600">{{ implode(', ', $profile['attributes']) ?: '-' }}</td>
                    <td class="px-4 py-3 text-xs text-slate-600">{{ implode(', ', $moduleMap[$type->id] ?? []) ?: 'None' }}</td>
                    <td class="px-4 py-3 text-right"><a href="{{ route('admin.industry-config.edit', $type) }}" class="text-sm font-medium text-slate-700 hover:underline">Configure</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
