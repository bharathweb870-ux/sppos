@extends('layouts.app')

@section('title', ($supplier ? 'Edit supplier' : 'Add supplier').' - '.$business->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('suppliers.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All suppliers</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $supplier ? 'Edit supplier: '.$supplier->name : 'Add supplier' }}</h1>
    </div>

    <form method="POST" action="{{ $supplier ? route('suppliers.update', $supplier) : route('suppliers.store') }}"
          class="grid max-w-3xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @if ($supplier)
            @method('PUT')
        @endif

        <div class="sm:col-span-2">
            <label for="name" class="block text-sm font-medium text-slate-700">Supplier name</label>
            <input id="name" name="name" type="text" required value="{{ old('name', $supplier?->name) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div>
            <label for="contact_person" class="block text-sm font-medium text-slate-700">Contact person</label>
            <input id="contact_person" name="contact_person" type="text" value="{{ old('contact_person', $supplier?->contact_person) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div>
            <label for="mobile" class="block text-sm font-medium text-slate-700">Mobile</label>
            <input id="mobile" name="mobile" type="text" value="{{ old('mobile', $supplier?->mobile) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email', $supplier?->email) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $supplier?->is_active ?? true)) class="rounded border-slate-300">
                Supplier is active
            </label>
        </div>

        <div class="sm:col-span-2">
            <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
            <input id="address" name="address" type="text" value="{{ old('address', $supplier?->address) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div class="sm:col-span-2">
            <label for="notes" class="block text-sm font-medium text-slate-700">Notes</label>
            <textarea id="notes" name="notes" rows="3"
                      class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">{{ old('notes', $supplier?->notes) }}</textarea>
        </div>

        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                {{ $supplier ? 'Save supplier' : 'Add supplier' }}
            </button>
        </div>
    </form>

    @if ($supplier && $tenantContext->hasPermission('suppliers.delete'))
        <div class="mt-6 max-w-3xl rounded-2xl border border-red-200 bg-red-50 p-5">
            <h2 class="text-sm font-semibold text-red-900">Delete this supplier</h2>
            <p class="mt-1 text-sm text-red-800">Suppliers with purchase orders cannot be deleted. Set them inactive instead.</p>
            <form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" class="mt-3"
                  data-confirm="Delete supplier {{ $supplier->name }}? This cannot be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete supplier</button>
            </form>
        </div>
    @endif
@endsection
