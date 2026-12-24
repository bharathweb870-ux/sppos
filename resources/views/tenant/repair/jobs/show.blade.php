@extends('layouts.app')
@section('title', 'Repair job '.$job->job_number.' - '.$business->name)
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('repair.jobs.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Jobs</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Repair job {{ $job->job_number }}</h1>
        <p class="text-sm text-slate-500">{{ $job->job_type }} &middot; {{ $job->status }} &middot; estimate: {{ $job->estimate_status }}</p>
    </div>
    @if ($tenantContext->hasPermission('repair.jobs.edit'))
        <a href="{{ route('repair.jobs.edit', $job) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Edit</a>
    @endif
</div>

@if (session('status'))
    <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">{{ $errors->first() }}</div>
@endif

<div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Details</h2>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm">
                <div><dt class="text-slate-500">Customer</dt><dd class="font-medium text-slate-900">{{ $job->customer?->name ?? '-' }}</dd></div>
                <div><dt class="text-slate-500">Device</dt><dd class="font-medium text-slate-900">{{ $job->device?->device_type ?? '-' }} {{ $job->device?->brand }} {{ $job->device?->model }}</dd></div>
                <div><dt class="text-slate-500">Vehicle</dt><dd class="font-medium text-slate-900">{{ $job->vehicle?->registration_number ?? '-' }}</dd></div>
                <div><dt class="text-slate-500">Technician</dt><dd class="font-medium text-slate-900">{{ $job->assignedEmployee?->name ?? '-' }}</dd></div>
                <div><dt class="text-slate-500">Branch</dt><dd class="font-medium text-slate-900">{{ $job->branch?->name ?? '-' }}</dd></div>
                <div><dt class="text-slate-500">Warranty</dt><dd class="font-medium text-slate-900">{{ $job->warranty_months }} months @if($job->warranty_end) (until {{ $job->warranty_end->format('Y-m-d') }}) @endif</dd></div>
            </dl>
            @if ($job->customer_complaint)<p class="mt-3 text-sm text-slate-700">Complaint: {{ $job->customer_complaint }}</p>@endif
            @if ($job->diagnosis)<p class="mt-1 text-sm text-slate-700">Diagnosis: {{ $job->diagnosis }}</p>@endif
            @if ($job->notes)<p class="mt-1 text-sm text-slate-500">Notes: {{ $job->notes }}</p>@endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Charges</h2>
            <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="py-2">Type</th><th class="py-2">Description</th><th class="py-2 text-right">Qty</th><th class="py-2 text-right">Unit price</th><th class="py-2 text-right">Total</th><th class="py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($job->items as $item)
                        <tr>
                            <td class="py-2 text-slate-600">{{ $item->type }}</td>
                            <td class="py-2 text-slate-900">{{ $item->description }} @if($item->deducted)<span class="text-xs text-emerald-600">(deducted)</span>@endif</td>
                            <td class="py-2 text-right text-slate-600">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }}</td>
                            <td class="py-2 text-right text-slate-600">{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="py-2 text-right font-medium text-slate-900">{{ number_format((float) $item->total, 2) }}</td>
                            <td class="py-2 text-right">
                                @if ($tenantContext->hasPermission('repair.charges.manage'))
                                    <form method="POST" action="{{ route('repair.jobs.charges.destroy', [$job, $item->id]) }}" class="inline" onsubmit="return confirm('Remove charge?')">@csrf @method('DELETE')<button class="text-sm text-red-600 hover:underline">Remove</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-slate-500">No charges yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
            @if ($tenantContext->hasPermission('repair.charges.manage'))
                <form method="POST" action="{{ route('repair.jobs.charges.store', $job) }}" class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-6">
                    @csrf
                    <select name="type" class="rounded-lg border border-slate-300 px-2 py-1 text-sm sm:col-span-1">
                        <option value="labour">Labour</option>
                        <option value="part">Part</option>
                        <option value="charge">Charge</option>
                    </select>
                    <input name="description" placeholder="Description" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm sm:col-span-2">
                    <input name="quantity" type="number" step="0.001" value="1" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <input name="unit_price" type="number" step="0.01" placeholder="Price" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <input name="tax_rate" type="number" step="0.01" placeholder="Tax %" value="0" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <input name="product_id" placeholder="Product ID (for parts)" class="sm:col-span-6 rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <button class="sm:col-span-6 rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Add charge</button>
                </form>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Payments</h2>
            <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="py-2">Date</th><th class="py-2">Method</th><th class="py-2">Reference</th><th class="py-2 text-right">Amount</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($job->payments as $p)
                        <tr><td class="py-2 text-slate-600">{{ $p->created_at?->format('Y-m-d H:i') }}</td><td class="py-2 text-slate-600">{{ $p->method }}</td><td class="py-2 text-slate-600">{{ $p->reference }}</td><td class="py-2 text-right font-medium text-slate-900">{{ number_format((float) $p->amount, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-slate-500">No payments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
            @if ($tenantContext->hasPermission('repair.payments.record'))
                <form method="POST" action="{{ route('repair.jobs.payments.store', $job) }}" class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-4">
                    @csrf
                    <input name="amount" type="number" step="0.01" placeholder="Amount" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <select name="method" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
                        <option value="cash">Cash</option><option value="card">Card</option><option value="bank">Bank</option><option value="other">Other</option>
                    </select>
                    <input name="reference" placeholder="Reference" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Record payment</button>
                </form>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Status history</h2>
            <ul class="space-y-2 text-sm">
                @foreach ($job->statusHistory as $h)
                    <li class="flex items-start gap-2">
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">{{ $h->to_status }}</span>
                        <span class="text-slate-500">{{ $h->created_at?->format('Y-m-d H:i') }} @if($h->changedBy) by {{ $h->changedBy->name }} @endif @if($h->notes) - {{ $h->notes }} @endif</span>
                    </li>
                @endforeach
            </ul>
        </div>

        @if ($job->warrantyClaims->count())
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Warranty claims</h2>
            <ul class="space-y-2 text-sm">
                @foreach ($job->warrantyClaims as $c)
                    <li>{{ $c->claim_date?->format('Y-m-d') }} - {{ $c->description }} ({{ $c->status }})</li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>

    <div class="space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Totals</h2>
            <dl class="space-y-1 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">Labour</dt><dd>{{ number_format((float) $job->labour_total, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Parts</dt><dd>{{ number_format((float) $job->parts_total, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Additional</dt><dd>{{ number_format((float) $job->additional_charges, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd>-{{ number_format((float) $job->discount_total, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Tax</dt><dd>{{ number_format((float) $job->tax_total, 2) }}</dd></div>
                <div class="flex justify-between border-t border-slate-200 pt-1 font-semibold"><dt>Total</dt><dd>{{ number_format((float) $job->total, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Paid</dt><dd>{{ number_format((float) $job->paid_total, 2) }}</dd></div>
                <div class="flex justify-between font-semibold text-red-600"><dt>Due</dt><dd>{{ number_format((float) $job->due_total, 2) }}</dd></div>
            </dl>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Actions</h2>
            <div class="space-y-2">
                @if ($tenantContext->hasPermission('repair.jobs.edit'))
                    <form method="POST" action="{{ route('repair.jobs.transition', $job) }}" class="flex gap-2">
                        @csrf
                        <select name="status" class="flex-1 rounded-lg border border-slate-300 px-2 py-1 text-sm">
                            @foreach ($statuses as $s)
                                @if ($job->canTransitionTo($s))
                                    <option value="{{ $s }}">{{ $s }}</option>
                                @endif
                            @endforeach
                        </select>
                        <input name="notes" placeholder="Notes" class="flex-1 rounded-lg border border-slate-300 px-2 py-1 text-sm">
                        <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Update status</button>
                    </form>
                @endif

                @if ($tenantContext->hasPermission('repair.jobs.approve') && $job->estimate_status !== 'approved')
                    <form method="POST" action="{{ route('repair.jobs.approve', $job) }}">
                        @csrf
                        <button class="w-full rounded-lg bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-700">Approve estimate</button>
                    </form>
                @endif

                @if ($tenantContext->hasPermission('repair.jobs.deliver') && in_array($job->status, ['completed','notified']))
                    <form method="POST" action="{{ route('repair.jobs.deliver', $job) }}">
                        @csrf
                        <button class="w-full rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-700">Mark delivered</button>
                    </form>
                @endif

                @if ($tenantContext->hasPermission('repair.warranty.manage'))
                    <form method="POST" action="{{ route('repair.jobs.warranty.store', $job) }}" class="flex gap-2">
                        @csrf
                        <input name="description" placeholder="Warranty claim description" required class="flex-1 rounded-lg border border-slate-300 px-2 py-1 text-sm">
                        <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Add claim</button>
                    </form>
                @endif

                @if ($tenantContext->hasPermission('repair.jobs.transition') && !in_array($job->status, ['delivered','cancelled']))
                    <form method="POST" action="{{ route('repair.jobs.cancel', $job) }}" onsubmit="return confirm('Cancel this job?')">
                        @csrf
                        <input name="reason" placeholder="Cancellation reason" required class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm">
                        <button class="mt-2 w-full rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700">Cancel job</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
