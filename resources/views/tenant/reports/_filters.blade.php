<form method="GET" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
    <div>
        <label class="mb-1 block text-xs font-medium text-slate-500">From</label>
        <input type="date" name="from" value="{{ $filters['from'] }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
    </div>
    <div>
        <label class="mb-1 block text-xs font-medium text-slate-500">To</label>
        <input type="date" name="to" value="{{ $filters['to'] }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
    </div>
    <div>
        <label class="mb-1 block text-xs font-medium text-slate-500">Branch</label>
        <select name="branch_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All branches</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex items-end gap-2 sm:col-span-2">
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Run report</button>
        <a href="{{ route(request()->route()->getName()) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        @if (($canExport ?? false) && request()->route()->getName() !== 'reports.index')
            <a href="{{ route('reports.export', array_merge(request()->only(['from', 'to', 'branch_id']), ['report' => str_replace('reports.', '', request()->route()->getName())])) }}"
               class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Export CSV</a>
        @endif
    </div>
</form>
