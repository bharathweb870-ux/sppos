@extends(app(\App\Tenancy\TenantContext::class)->isPosInterface() || session('pos_mode', false) ? 'layouts.pos' : 'layouts.app')

@section('title', 'Modifiers')

@section('content')
<div class="space-y-6">
    <h1 class="text-2xl font-semibold text-slate-900">Product modifiers</h1>

    <form method="POST" action="{{ route('restaurant.modifiers.groups.store') }}" class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 md:grid-cols-4">
        @csrf
        <input name="name" placeholder="Group name" class="rounded border border-slate-300 px-3 py-2 text-sm" required>
        <input name="description" placeholder="Description" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_required" value="1"> Required</label>
        <input name="min_selections" type="number" min="0" placeholder="Min" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <input name="max_selections" type="number" min="1" placeholder="Max" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Add group</button>
    </form>

    @foreach ($groups as $group)
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-semibold text-slate-900">{{ $group->name }}</h2>
                    <p class="text-xs text-slate-500">{{ $group->is_required ? 'Required' : 'Optional' }} · min {{ $group->min_selections }} · max {{ $group->max_selections ?? 'unlimited' }}</p>
                </div>
                <form method="POST" action="{{ route('restaurant.modifiers.groups.destroy', $group) }}" onsubmit="return confirm('Delete this group?')">
                    @csrf @method('DELETE')
                    <button class="text-xs text-rose-600 hover:underline">Delete</button>
                </form>
            </div>

            <form method="POST" action="{{ route('restaurant.modifiers.groups.update', $group) }}" class="mt-2 flex flex-wrap gap-2">
                @csrf @method('PUT')
                <input name="name" value="{{ $group->name }}" class="rounded border border-slate-300 px-2 py-1 text-xs">
                <input name="min_selections" type="number" min="0" value="{{ $group->min_selections }}" class="w-16 rounded border border-slate-300 px-2 py-1 text-xs">
                <input name="max_selections" type="number" min="1" value="{{ $group->max_selections }}" class="w-16 rounded border border-slate-300 px-2 py-1 text-xs">
                <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_required" value="1" @checked($group->is_required)> Required</label>
                <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_active" value="1" @checked($group->is_active)> Active</label>
                <button class="rounded border border-slate-300 px-2 py-1 text-xs">Update</button>
            </form>

            <form method="POST" action="{{ route('restaurant.modifiers.options.store', $group) }}" class="mt-3 flex flex-wrap gap-2">
                @csrf
                <input name="name" placeholder="Option" class="rounded border border-slate-300 px-2 py-1 text-xs" required>
                <input name="price_adjustment" type="number" step="0.01" placeholder="Price" class="w-24 rounded border border-slate-300 px-2 py-1 text-xs">
                <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_default" value="1"> Default</label>
                <button class="rounded border border-slate-300 px-2 py-1 text-xs">Add option</button>
            </form>

            <div class="mt-3 space-y-1">
                @foreach ($group->options as $option)
                    <div class="flex items-center justify-between rounded bg-slate-50 px-3 py-1 text-sm">
                        <span>{{ $option->name }} (+{{ number_format((float) $option->price_adjustment, 2) }})</span>
                        <span class="text-xs text-slate-500">{{ $option->is_default ? 'Default' : '' }} {{ $option->is_active ? '' : '(inactive)' }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    <div class="rounded-lg border border-slate-200 bg-white p-4">
        <h2 class="font-semibold text-slate-900">Assign modifiers to product</h2>
        <form method="POST" action="{{ route('restaurant.modifiers.assign') }}" class="mt-3 grid gap-3 md:grid-cols-3">
            @csrf
            <select name="product_id" class="rounded border border-slate-300 px-3 py-2 text-sm">
                @foreach ($products as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
            <select name="modifier_group_ids[]" multiple class="rounded border border-slate-300 px-3 py-2 text-sm" size="6">
                @foreach ($groups as $group)
                    <option value="{{ $group->id }}">{{ $group->name }}</option>
                @endforeach
            </select>
            <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Save assignment</button>
        </form>
    </div>
</div>
@endsection