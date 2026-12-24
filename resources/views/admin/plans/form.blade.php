@extends('layouts.admin')

@section('title', ($plan->exists ? 'Edit plan' : 'New plan').' - Platform Admin')
@section('heading', $plan->exists ? 'Edit plan' : 'New plan')

@section('content')
    <div class="mb-6">
        <a href="{{ route('admin.plans.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All plans</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $plan->exists ? 'Edit plan: '.$plan->name : 'New plan' }}</h1>
    </div>

    <form method="POST" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}"
          class="grid max-w-3xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @if ($plan->exists)
            @method('PUT')
        @endif

        <div>
            <label class="block text-sm font-medium text-slate-700">Plan name</label>
            <input name="name" type="text" required value="{{ old('name', $plan->name) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Slug</label>
            <input name="slug" type="text" required value="{{ old('slug', $plan->slug) }}" placeholder="e.g. professional"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Description</label>
            <input name="description" type="text" value="{{ old('description', $plan->description) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Monthly price</label>
            <input name="monthly_price" type="number" step="0.01" min="0" required value="{{ old('monthly_price', $plan->monthly_price ?? '0') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Annual price</label>
            <input name="annual_price" type="number" step="0.01" min="0" required value="{{ old('annual_price', $plan->annual_price ?? '0') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Trial days</label>
            <input name="trial_days" type="number" min="0" max="365" required value="{{ old('trial_days', $plan->trial_days ?? 14) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div></div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Max branches</label>
            <input name="max_branches" type="number" min="1" value="{{ old('max_branches', $plan->max_branches) }}" placeholder="Blank = unlimited"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Max employees</label>
            <input name="max_employees" type="number" min="1" value="{{ old('max_employees', $plan->max_employees) }}" placeholder="Blank = unlimited"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Max products</label>
            <input name="max_products" type="number" min="1" value="{{ old('max_products', $plan->max_products) }}" placeholder="Blank = unlimited"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Features (comma separated)</label>
            <input name="features" type="text" value="{{ old('features', is_array($plan->features) ? implode(', ', $plan->features) : '') }}"
                   placeholder="pos, inventory, reports"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan->is_active)) class="rounded border-slate-300">
                Plan is active and can be selected
            </label>
        </div>
        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                {{ $plan->exists ? 'Save plan' : 'Create plan' }}
            </button>
        </div>
    </form>
@endsection
