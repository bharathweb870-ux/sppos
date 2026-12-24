@extends('layouts.app')
@section('title', ($warehouse ? 'Edit warehouse' : 'Add warehouse').' - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('warehouses.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All warehouses</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $warehouse ? 'Edit warehouse: '.$warehouse->name : 'Add warehouse' }}</h1>
</div>
<form method="POST" action="{{ $warehouse ? route('warehouses.update', $warehouse) : route('warehouses.store') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @csrf
    @if ($warehouse) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="block text-sm font-medium text-slate-700">Warehouse name</label>
            <input name="name" type="text" required value="{{ old('name', $warehouse?->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Code</label>
            <input name="code" type="text" required value="{{ old('code', $warehouse?->code) }}" placeholder="WH-MAIN" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Branch</label>
            <select name="branch_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected((int) old('branch_id', $warehouse?->branch_id) === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Address</label>
            <input name="address" type="text" value="{{ old('address', $warehouse?->address) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
            <input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $warehouse?->is_active ?? true)) class="rounded border-slate-300"> Warehouse is active
        </label>
    </div>
    <div>
        <h2 class="text-sm font-semibold text-slate-900">Storage locations / bins</h2>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            @for ($i = 0; $i < 4; $i++)
                @php($loc = $locations->values()->get($i))
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <input name="locations[{{ $i }}][code]" type="text" value="{{ old("locations.$i.code", $loc?->code) }}" placeholder="Bin code e.g. A-01" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <input name="locations[{{ $i }}][name]" type="text" value="{{ old("locations.$i.name", $loc?->name) }}" placeholder="Location name" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
            @endfor
        </div>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $warehouse ? 'Save warehouse' : 'Add warehouse' }}</button>
        <a href="{{ route('warehouses.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a>
    </div>
</form>
@if ($warehouse && $tenantContext->hasPermission('warehouses.delete'))
    <form method="POST" action="{{ route('warehouses.destroy', $warehouse) }}" class="mt-6" data-confirm="Delete warehouse {{ $warehouse->name }}?">
        @csrf @method('DELETE')
        <button class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Delete warehouse</button>
    </form>
@endif
@endsection
