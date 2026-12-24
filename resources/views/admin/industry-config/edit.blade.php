@extends('layouts.admin')
@section('title', 'Configure '.$businessType->name)
@section('heading', 'Industry configuration: '.$businessType->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('admin.industry-config.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Industry configuration</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $businessType->name }} <span class="text-base font-normal text-slate-500">({{ $businessType->slug }})</span></h1>
</div>
<div class="grid gap-6 lg:grid-cols-2">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Product &amp; inventory profile</h2>
        <dl class="mt-3 space-y-1 text-sm text-slate-600">
            <div><span class="font-medium text-slate-800">Profile:</span> {{ $profile['label'] }}</div>
            <div><span class="font-medium text-slate-800">Default product type:</span> {{ ucfirst(str_replace('_', ' ', $profile['default_product_type'])) }}</div>
            <div><span class="font-medium text-slate-800">Product types:</span> {{ implode(', ', $profile['product_types']) }}</div>
            <div><span class="font-medium text-slate-800">Attributes:</span> {{ implode(', ', $profile['attributes']) ?: '-' }}</div>
            <div><span class="font-medium text-slate-800">Units:</span> {{ implode(', ', $profile['units']) }}</div>
            <div><span class="font-medium text-slate-800">Features:</span>
                {{ implode(', ', array_keys(array_filter($profile['features']))) ?: 'None' }}
            </div>
        </dl>
        <p class="mt-3 text-xs text-slate-400">Profile data comes from config/industry_profiles.php and config/modules.php.</p>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Module compatibility</h2>
        <p class="mt-1 text-sm text-slate-500">Saving stores database overrides for this business type. Config default: {{ implode(', ', $configKeys) ?: 'none' }}.</p>
        <form method="POST" action="{{ route('admin.industry-config.update', $businessType) }}" class="mt-4 space-y-3">
            @csrf @method('PUT')
            @php($selected = old('modules', $overrides->isNotEmpty() ? $overrides->keys()->all() : $configKeys))
            @foreach ($allModules as $moduleKey)
                <label class="flex items-start gap-2 rounded-lg border border-slate-200 p-3 text-sm">
                    <input type="checkbox" name="modules[]" value="{{ $moduleKey }}" @checked(in_array($moduleKey, (array) $selected, true)) class="mt-0.5 rounded border-slate-300">
                    <span>
                        <span class="font-medium text-slate-800">{{ $moduleDefinitions[$moduleKey]['label'] ?? $moduleKey }}</span>
                        <span class="block text-xs text-slate-500">{{ $moduleDefinitions[$moduleKey]['description'] ?? '' }}</span>
                    </span>
                </label>
            @endforeach
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save compatibility</button>
        </form>
    </section>
</div>
@endsection
