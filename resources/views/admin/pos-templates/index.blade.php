@extends('layouts.admin')

@section('title', 'POS templates - Platform Admin')
@section('heading', 'POS templates')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">POS templates</h1>
            <p class="mt-1 text-sm text-slate-500">Default POS layout, modules, attributes, units and receipt settings per business type.</p>
        </div>
        <a href="{{ route('admin.pos-templates.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New template</a>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Template</th>
                    <th class="px-4 py-3">Layout</th>
                    <th class="px-4 py-3">Default modules</th>
                    <th class="px-4 py-3">Receipt</th>
                    <th class="px-4 py-3">Inventory</th>
                    <th class="px-4 py-3 text-right">Types</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($templates as $template)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $template->name }}</p>
                            <p class="text-xs text-slate-500">{{ $template->key }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $template->layout_key }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ is_array($template->default_modules) && $template->default_modules !== [] ? implode(', ', $template->default_modules) : '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $template->receipt_format }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $template->inventory_mode }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $template->business_types_count }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $template->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                {{ $template->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex justify-end gap-3">
                                <a href="{{ route('admin.pos-templates.edit', $template) }}" class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                                <form method="POST" action="{{ route('admin.pos-templates.toggle', $template) }}">
                                    @csrf
                                    <button type="submit" class="text-sm font-medium text-slate-600 hover:underline">{{ $template->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-slate-500">No POS templates yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
