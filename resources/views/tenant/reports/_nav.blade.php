<div class="mb-4 flex flex-wrap gap-2">
    @foreach ([
        'reports.index' => 'Overview',
        'reports.sales' => 'Sales',
        'reports.inventory' => 'Inventory',
        'reports.purchases' => 'Purchases',
        'reports.finance' => 'Finance',
    ] as $route => $label)
        <a href="{{ route($route, request()->only(['from', 'to', 'branch_id'])) }}"
           class="rounded-lg px-3 py-1.5 text-sm font-medium {{ request()->routeIs($route) ? 'bg-slate-900 text-white' : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">
            {{ $label }}
        </a>
    @endforeach
</div>
