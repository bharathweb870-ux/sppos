@extends($layout ?? 'layouts.pos')

@section('title', 'Cash registers - '.$business->name)

@section('content')
    @php
        $movementLabels = [
            'sale_payment' => 'Cash sale',
            'refund' => 'Cash refund',
            'cash_in' => 'Cash in',
            'cash_out' => 'Cash out',
        ];
        $openBranchIds = $openSessions->pluck('branch_id')->all();
        $availableBranches = $branches->reject(fn ($branch) => in_array($branch->id, $openBranchIds, true));
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Cash registers</h1>
            <p class="mt-1 text-sm text-slate-500">Open a register before you take cash. Close it at the end of the shift and count the cash.</p>
        </div>
        @if ($tenantContext->hasPermission('sales.create'))
            <a href="{{ route('pos.index') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Go to point of sale</a>
        @endif
    </div>

    @forelse ($openSessions as $session)
        @php
            $sessionExpected = $expected[$session->id] ?? 0.0;
        @endphp
        <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900">{{ $session->branch?->name }} &middot; {{ $session->register?->name }}</h2>
                    <p class="mt-1 text-sm text-slate-500">Opened {{ $session->opened_at?->format('Y-m-d H:i') }} &middot; Opening balance {{ number_format((float) $session->opening_balance, 2) }} {{ $business->currency }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs uppercase tracking-wide text-slate-500">Expected in drawer</p>
                    <p class="text-2xl font-semibold text-slate-900">{{ number_format($sessionExpected, 2) }} {{ $business->currency }}</p>
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Time</th>
                            <th class="px-3 py-2">Type</th>
                            <th class="px-3 py-2">Note</th>
                            <th class="px-3 py-2 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($session->movements as $movement)
                            <tr>
                                <td class="px-3 py-2 text-slate-600">{{ $movement->created_at?->format('Y-m-d H:i') }}</td>
                                <td class="px-3 py-2 text-slate-800">{{ $movementLabels[$movement->type] ?? $movement->type }}</td>
                                <td class="px-3 py-2 text-slate-500">{{ $movement->note ?: '-' }}</td>
                                <td class="px-3 py-2 text-right font-medium {{ (float) $movement->amount < 0 ? 'text-red-600' : 'text-emerald-700' }}">
                                    {{ (float) $movement->amount > 0 ? '+' : '' }}{{ number_format((float) $movement->amount, 2) }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-4 text-center text-slate-500">No cash movements yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($tenantContext->hasPermission('sales.create'))
                <div class="mt-5 grid gap-4 border-t border-slate-100 pt-5 md:grid-cols-3">
                    <form method="POST" action="{{ route('cash.movement', $session) }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="direction" value="in">
                        <p class="text-sm font-medium text-slate-700">Cash in</p>
                        <input name="amount" type="number" step="0.01" min="0.01" required placeholder="Amount"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <input name="note" type="text" maxlength="255" placeholder="Note (optional)"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add cash</button>
                    </form>

                    <form method="POST" action="{{ route('cash.movement', $session) }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="direction" value="out">
                        <p class="text-sm font-medium text-slate-700">Cash out</p>
                        <input name="amount" type="number" step="0.01" min="0.01" required placeholder="Amount"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <input name="note" type="text" maxlength="255" placeholder="Note (optional)"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Remove cash</button>
                    </form>

                    <form method="POST" action="{{ route('cash.close', $session) }}" class="space-y-2"
                          data-confirm="Close this register session? You cannot take more cash payments for this branch until you open a new session.">
                        @csrf
                        <p class="text-sm font-medium text-slate-700">Close register</p>
                        <input name="counted_balance" type="number" step="0.01" min="0" required
                               value="{{ number_format($sessionExpected, 2, '.', '') }}" placeholder="Counted cash"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <p class="text-xs text-slate-500">Enter the cash you counted in the drawer.</p>
                        <button type="submit" class="rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white hover:bg-red-700">Close register</button>
                    </form>
                </div>
            @endif
        </section>
    @empty
        <div class="mb-6 rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
            You have no open register session.
        </div>
    @endforelse

    @if ($tenantContext->hasPermission('sales.create') && $availableBranches->isNotEmpty())
        <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Open a register session</h2>
            <form method="POST" action="{{ route('cash.open') }}" class="mt-3 grid gap-3 sm:grid-cols-4">
                @csrf
                <div>
                    <label for="open_branch_id" class="block text-xs font-medium text-slate-600">Branch</label>
                    <select id="open_branch_id" name="branch_id" required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        @foreach ($availableBranches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="opening_balance" class="block text-xs font-medium text-slate-600">Opening cash ({{ $business->currency }})</label>
                    <input id="opening_balance" name="opening_balance" type="number" step="0.01" min="0" required value="{{ old('opening_balance', '0.00') }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="flex items-end sm:col-span-2">
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Open register</button>
                </div>
            </form>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Your recent closed sessions</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Branch</th>
                        <th class="px-3 py-2">Opened</th>
                        <th class="px-3 py-2">Closed</th>
                        <th class="px-3 py-2 text-right">Opening</th>
                        <th class="px-3 py-2 text-right">Expected</th>
                        <th class="px-3 py-2 text-right">Counted</th>
                        <th class="px-3 py-2 text-right">Difference</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($history as $session)
                        <tr>
                            <td class="px-3 py-2 text-slate-700">{{ $session->branch?->name }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $session->opened_at?->format('Y-m-d H:i') }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $session->closed_at?->format('Y-m-d H:i') }}</td>
                            <td class="px-3 py-2 text-right text-slate-700">{{ number_format((float) $session->opening_balance, 2) }}</td>
                            <td class="px-3 py-2 text-right text-slate-700">{{ number_format((float) $session->expected_balance, 2) }}</td>
                            <td class="px-3 py-2 text-right text-slate-700">{{ number_format((float) $session->closing_balance, 2) }}</td>
                            <td class="px-3 py-2 text-right font-medium {{ (float) $session->difference < 0 ? 'text-red-600' : ((float) $session->difference > 0 ? 'text-amber-700' : 'text-slate-500') }}">
                                {{ number_format((float) $session->difference, 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-slate-500">No closed sessions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
