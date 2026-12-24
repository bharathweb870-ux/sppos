@extends('layouts.app')

@section('title', 'Suppliers - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Suppliers</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $suppliers->total() }} suppliers in this business.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('purchase-orders.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Purchase orders</a>
            @if ($tenantContext->hasPermission('suppliers.create'))
                <a href="{{ route('suppliers.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add supplier</a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('suppliers.index') }}" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search name, contact, mobile or email"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none sm:col-span-2">
        <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="all" @selected($filters['status'] === 'all')>All statuses</option>
            <option value="active" @selected($filters['status'] === 'active')>Active</option>
            <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
        </select>
        <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('suppliers.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Contact</th>
                    <th class="px-4 py-3">Mobile</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3 text-right">Purchase orders</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($suppliers as $supplier)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $supplier->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $supplier->contact_person ?: '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $supplier->mobile ?: '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $supplier->email ?: '-' }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $supplier->purchase_orders_count }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $supplier->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                {{ $supplier->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if ($tenantContext->hasPermission('suppliers.edit'))
                                <a href="{{ route('suppliers.edit', $supplier) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No suppliers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $suppliers->links() }}</div>
@endsection
