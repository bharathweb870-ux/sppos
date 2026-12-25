@extends(app(\App\Tenancy\TenantContext::class)->isPosInterface() || session('pos_mode', false) ? 'layouts.pos' : 'layouts.app')

@section('title', 'Restaurant reports')

@section('content')
<div class="space-y-6">
    <h1 class="text-2xl font-semibold text-slate-900">Restaurant reports</h1>

    <form method="GET" action="{{ route('restaurant.reports.index') }}" class="flex flex-wrap gap-3">
        <select name="branch_id" class="rounded border border-slate-300 px-3 py-2 text-sm">
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected($branch->id === $branchId)>{{ $branch->name }}</option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ $from }}" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <input type="date" name="to" value="{{ $to }}" class="rounded border border-slate-300 px-3 py-2 text-sm">
        <select name="order_type" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <option value="">All types</option>
            <option value="dine_in" @selected($orderType === 'dine_in')>Dine in</option>
            <option value="takeaway" @selected($orderType === 'takeaway')>Takeaway</option>
            <option value="delivery" @selected($orderType === 'delivery')>Delivery</option>
        </select>
        <select name="waiter_id" class="rounded border border-slate-300 px-3 py-2 text-sm">
            <option value="">All waiters</option>
            @foreach ($waiters as $waiter)
                <option value="{{ $waiter->id }}" @selected((string) $waiterId === (string) $waiter->id)>{{ $waiter->name }}</option>
            @endforeach
        </select>
        <button class="rounded bg-slate-900 px-3 py-2 text-sm font-medium text-white">Filter</button>
    </form>

    <div class="grid gap-4 sm:grid-cols-4">
        <div class="rounded-lg border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Orders</div><div class="text-2xl font-semibold">{{ $summary['orders'] }}</div></div>
        <div class="rounded-lg border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Total</div><div class="text-2xl font-semibold">{{ $summary['total'] }}</div></div>
        <div class="rounded-lg border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Cancelled</div><div class="text-2xl font-semibold">{{ $summary['cancelled'] }}</div></div>
        <div class="rounded-lg border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Outstanding</div><div class="text-2xl font-semibold">{{ $summary['outstanding'] }}</div></div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="font-semibold text-slate-900">By order type</h2>
            @foreach ($byType as $type => $data)
                <div class="mt-2 flex justify-between text-sm"><span>{{ ucfirst(str_replace('_', ' ', $type)) }}</span><span>{{ $data['count'] }} · {{ $data['total'] }}</span></div>
            @endforeach
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="font-semibold text-slate-900">By waiter</h2>
            @foreach ($byWaiter as $data)
                <div class="mt-2 flex justify-between text-sm"><span>{{ $data['name'] }}</span><span>{{ $data['count'] }} · {{ $data['total'] }}</span></div>
            @endforeach
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="font-semibold text-slate-900">By table</h2>
            @foreach ($byTable as $data)
                <div class="mt-2 flex justify-between text-sm"><span>{{ $data['name'] }}</span><span>{{ $data['count'] }} · {{ $data['total'] }}</span></div>
            @endforeach
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-4">
        <h2 class="font-semibold text-slate-900">Modifier sales</h2>
        <div class="mt-3 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr><th class="px-3 py-2">Group</th><th class="px-3 py-2">Option</th><th class="px-3 py-2">Qty</th><th class="px-3 py-2">Total</th></tr>
            </thead>
            <tbody>
                @foreach ($modifierSales as $row)
                    <tr class="border-t border-slate-100">
                        <td class="px-3 py-2">{{ $row->group_name }}</td>
                        <td class="px-3 py-2">{{ $row->option_name }}</td>
                        <td class="px-3 py-2">{{ (int) $row->qty }}</td>
                        <td class="px-3 py-2">{{ number_format((float) $row->total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>
@endsection