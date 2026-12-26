@extends('layouts.pos')

@section('title', 'Payment - '.$business->name)

@section('content')
    @php
        $template = $posTemplate ?? ['name' => 'General POS', 'layout_key' => 'standard_grid', 'inventory_mode' => 'standard', 'is_fallback' => false];
        $layoutKey = $template['layout_key'] ?? 'standard_grid';
        $isRestaurantTemplate = in_array($layoutKey, ['restaurant_grid', 'quick_drinks', 'quick_order', 'production_orders', 'events_orders'], true);
        $notePlaceholder = match (true) {
            ($restaurantEnabled ?? false) => 'Kitchen / order note (optional)',
            $layoutKey === 'bulk_grid' => 'Wholesale reference / dispatch note (optional)',
            $layoutKey === 'service_jobs' => 'Service job / staff note (optional)',
            $layoutKey === 'rental_assets' => 'Rental period / asset note (optional)',
            default => 'Sale note (optional)',
        };
        $sessionOrderType = session('pos_order_type', 'dine_in');
        $sessionTableId = session('pos_restaurant_table_id');
        $orderTypeLabels = ['dine_in' => 'Dine in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'];
    @endphp
    <div class="kd-pos mx-auto flex w-full max-w-6xl flex-col gap-3 pb-[calc(88px+env(safe-area-inset-bottom))] lg:pb-0" data-pos-layout="{{ $layoutKey }}" data-pos-flow="{{ $isRestaurantTemplate ? 'food-beverage' : 'retail' }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <a href="{{ route('pos.index') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-white text-kd-primary shadow-sm ring-1 ring-kd-outline/25 transition hover:bg-kd-surface-low" aria-label="Back to POS">
                    <span class="material-symbols-outlined">arrow_back</span>
                </a>
                <div>
                    <h1 class="text-xl font-extrabold text-kd-on-surface sm:text-2xl">Payment</h1>
                    <p class="text-xs text-kd-secondary-text">{{ $business->name }} &middot; {{ $branch->name ?? '' }}</p>
                </div>
            </div>
            <span class="rounded-full bg-kd-primary-soft/15 px-3 py-1 text-xs font-bold text-kd-primary">POS template: {{ $template['name'] }}</span>
        </div>

        @if ($cart['lines'] === [])
            <div class="rounded-2xl border border-dashed border-kd-outline/40 bg-white p-8 text-center">
                <span class="material-symbols-outlined text-[36px] text-kd-secondary-text/50">shopping_cart</span>
                <p class="mt-1 text-sm font-semibold text-kd-secondary-text">The cart is empty.</p>
                <a href="{{ route('pos.index') }}" class="mt-4 inline-flex items-center gap-1 rounded-full bg-kd-primary px-4 py-2 text-sm font-bold text-white hover:opacity-90">Back to POS</a>
            </div>
        @else
            <div class="grid gap-3 lg:grid-cols-12">
                {{-- Order summary: below the payment form on mobile, left column on desktop. --}}
                <section class="order-2 flex flex-col gap-3 lg:order-1 lg:col-span-5 xl:col-span-4">
                    <div class="rounded-2xl border border-kd-outline/25 bg-kd-surface-low p-4">
                        <div class="kd-ticket rounded-t-xl bg-white p-4 shadow-sm">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h2 class="text-lg font-extrabold text-kd-on-surface">Order Summary</h2>
                                    <p class="text-sm text-kd-secondary-text">{{ $customer?->name ?? 'Walk-in customer' }}</p>
                                </div>
                                @if (($restaurantEnabled ?? false))
                                    <span class="rounded-full bg-kd-primary-soft/15 px-2.5 py-1 text-xs font-bold text-kd-primary">{{ $orderTypeLabels[$sessionOrderType] ?? 'Dine in' }}</span>
                                @endif
                            </div>

                            <div class="my-3 space-y-2 border-y border-dashed border-kd-outline/50 py-3">
                                @foreach ($cart['lines'] as $line)
                                    <div class="flex items-start justify-between gap-2 text-sm">
                                        <div class="min-w-0">
                                            <p class="break-words font-semibold text-kd-on-surface">{{ $line['name'] }}
                                                <span class="text-kd-secondary-text">&times; {{ rtrim(rtrim(number_format($line['quantity'], 3, '.', ''), '0'), '.') }}</span>
                                            </p>
                                            @if (! empty($line['modifiers']))
                                                <p class="mt-0.5 text-[11px] italic text-kd-secondary-text">
                                                    @foreach ((array) $line['modifiers'] as $modifier)
                                                        {{ is_array($modifier) ? ($modifier['name'] ?? '') : $modifier }}@if (! $loop->last), @endif
                                                    @endforeach
                                                </p>
                                            @endif
                                        </div>
                                        <span class="shrink-0 font-bold text-kd-on-surface">{{ number_format($line['line_total'], 2) }}</span>
                                    </div>
                                @endforeach
                            </div>

                            <dl class="space-y-1 text-sm">
                                <div class="flex justify-between text-kd-secondary-text"><dt>Subtotal</dt><dd>{{ number_format($cart['subtotal'], 2) }}</dd></div>
                                <div class="flex justify-between text-kd-secondary-text"><dt>Discount</dt><dd class="flex items-center gap-2">-{{ number_format($cart['discount_total'], 2) }} @if ($tenantContext->hasPermission('sales.discount'))<button type="button" id="pos-payment-discount-edit" class="text-xs font-bold text-kd-primary hover:underline">Edit</button>@endif</dd></div>
                                <div class="flex justify-between text-kd-secondary-text"><dt>Tax</dt><dd>{{ number_format($cart['tax_total'], 2) }}</dd></div>
                                <div class="flex items-baseline justify-between border-t border-kd-outline/40 pt-2">
                                    <dt class="text-lg font-bold text-kd-on-surface">Total</dt>
                                    <dd class="text-2xl font-extrabold text-kd-primary">{{ number_format($cart['total'], 2) }} {{ $business->currency }}</dd>
                                </div>
                            </dl>
                        </div>
                        <div class="mt-5 flex items-start gap-2 rounded-xl border border-kd-outline/25 bg-white p-3">
                            <span class="material-symbols-outlined text-[20px] text-kd-primary">info</span>
                            <p class="text-xs text-kd-secondary-text">Check the order items with the customer before you complete the payment.</p>
                        </div>
                    </div>
                </section>

                {{-- Payment form: first on mobile for fast checkout. --}}
                <section class="order-1 lg:order-2 lg:col-span-7 xl:col-span-8">
                    <div class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm sm:p-5">
                        <h2 class="text-lg font-extrabold text-kd-on-surface">Select Payment Method</h2>

                        <form id="checkout-form" method="POST" action="{{ route('pos.checkout') }}" class="mt-3 space-y-4">
                            @csrf
                            @php
                                // Received amount starts empty. The cashier enters it by hand.
                                $paymentRows = old('payments', [['method' => 'cash', 'amount' => '']]);
                            @endphp

                            @if ($restaurantEnabled ?? false)
                                <div class="grid gap-2 rounded-xl border border-kd-outline/25 bg-kd-surface-low p-3 sm:grid-cols-2">
                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-kd-secondary-text" for="payment-order-type">Order type</label>
                                        <select id="payment-order-type" name="order_type" class="mt-1 w-full rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-semibold text-kd-on-surface focus:border-kd-primary-soft focus:outline-none">
                                            <option value="dine_in" @selected($sessionOrderType === 'dine_in')>Dine in</option>
                                            <option value="takeaway" @selected($sessionOrderType === 'takeaway')>Takeaway</option>
                                            <option value="delivery" @selected($sessionOrderType === 'delivery')>Delivery</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-kd-secondary-text" for="payment-table">Table</label>
                                        <select id="payment-table" name="restaurant_table_id" class="mt-1 w-full rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-semibold text-kd-on-surface focus:border-kd-primary-soft focus:outline-none">
                                            <option value="">No table</option>
                                            @foreach ($restaurantTables as $table)
                                                <option value="{{ $table->id }}" @selected((string) $sessionTableId === (string) $table->id)>{{ $table->name }} ({{ $table->capacity }} seats)</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            @endif

                            {{-- Quick payment method cards (set the first payment row). --}}
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                                @foreach ($methods as $value => $label)
                                    <button type="button" data-payment-method="{{ $value }}"
                                            class="payment-btn flex min-h-[64px] flex-col items-center justify-center gap-1 rounded-xl border-2 border-kd-outline/25 bg-white p-2 text-xs font-bold text-kd-secondary-text transition hover:border-kd-primary-soft sm:min-h-[76px] sm:p-3 sm:text-sm">
                                        <span class="material-symbols-outlined text-[24px] sm:text-[26px]">{{ ['cash' => 'payments', 'card' => 'credit_card', 'bank' => 'account_balance', 'bank_transfer' => 'account_balance', 'mobile' => 'smartphone', 'qr' => 'qr_code_2'][$value] ?? 'account_balance_wallet' }}</span>
                                        <span>{{ $label }}</span>
                                    </button>
                                @endforeach
                            </div>

                            <div class="rounded-xl border border-kd-primary/20 bg-kd-primary-soft/10 p-3 text-sm">
                                <div class="flex items-baseline justify-between gap-2 border-b border-kd-outline/30 pb-2">
                                    <span class="text-xs font-bold uppercase tracking-wider text-kd-secondary-text">Total payable</span>
                                    <span class="text-2xl font-extrabold leading-none text-kd-primary"><span id="total-payable">{{ number_format($cart['total'], 2, '.', '') }}</span> <span class="text-sm font-bold">{{ $business->currency }}</span></span>
                                </div>
                                <div class="mt-1.5 flex justify-between py-0.5"><span class="text-kd-secondary-text">Total received</span><span id="total-received" class="font-bold text-kd-on-surface">0.00</span></div>
                                <div class="flex justify-between py-0.5"><span class="text-kd-secondary-text">Remaining balance</span><span id="remaining-balance" class="font-bold text-kd-on-surface">{{ number_format($cart['total'], 2, '.', '') }}</span></div>
                                <div class="flex justify-between py-0.5 text-emerald-700"><span>Change to return (cash)</span><span id="change-return" class="font-bold">0.00</span></div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button type="button" data-quick-amount="exact" class="min-h-[40px] rounded-lg bg-kd-surface-container px-3 py-2 text-xs font-bold text-kd-on-surface hover:bg-kd-surface-high sm:text-sm">Exact cash</button>
                                <button type="button" data-quick-amount="100" class="min-h-[40px] rounded-lg bg-kd-surface-container px-3 py-2 text-xs font-bold text-kd-on-surface hover:bg-kd-surface-high sm:text-sm">100</button>
                                <button type="button" data-quick-amount="500" class="min-h-[40px] rounded-lg bg-kd-surface-container px-3 py-2 text-xs font-bold text-kd-on-surface hover:bg-kd-surface-high sm:text-sm">500</button>
                                <button type="button" data-quick-amount="1000" class="min-h-[40px] rounded-lg bg-kd-surface-container px-3 py-2 text-xs font-bold text-kd-on-surface hover:bg-kd-surface-high sm:text-sm">1000</button>
                            </div>

                            <div>
                                <p class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-kd-secondary-text">Payment lines</p>
                                <div id="payment-rows" class="space-y-2">
                                    @foreach ($paymentRows as $index => $row)
                                        <div data-payment-row class="grid grid-cols-[minmax(0,1fr)_44px] items-center gap-2 rounded-xl border border-kd-outline/25 bg-white p-2 sm:flex sm:flex-nowrap">
                                            <select name="payments[{{ $index }}][method]" class="col-span-2 w-full min-w-0 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-2.5 py-2.5 text-sm font-semibold text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none sm:col-auto sm:w-auto sm:flex-none">
                                                @foreach ($methods as $value => $label)
                                                    <option value="{{ $value }}" @selected(($row['method'] ?? 'cash') === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <input name="payments[{{ $index }}][amount]" type="number" step="0.01" min="0" inputmode="decimal" autocomplete="off"
                                                   value="{{ $row['amount'] ?? '' }}" placeholder="Amount received" aria-label="Payment amount"
                                                   class="min-h-[48px] min-w-0 w-full flex-1 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2.5 text-base font-bold text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                                            <button type="button" data-remove-payment class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-kd-outline/30 text-kd-secondary-text hover:bg-red-50 hover:text-red-600" title="Remove payment row" aria-label="Remove payment row">
                                                <span class="material-symbols-outlined text-[20px]">close</span>
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <button type="button" id="add-payment" class="inline-flex items-center gap-1 text-sm font-bold text-kd-primary hover:underline">
                                <span class="material-symbols-outlined text-[18px]">add</span>
                                Add payment method (split payment)
                            </button>

                            <textarea name="note" rows="2" placeholder="{{ $notePlaceholder }}" maxlength="500"
                                      class="w-full rounded-xl border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">{{ old('note') }}</textarea>

                            {{-- Fixed to the bottom on mobile/tablet so Complete Sale stays visible. --}}
                            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-kd-outline/25 bg-white/95 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-[0_-4px_16px_rgba(15,23,42,0.08)] backdrop-blur lg:static lg:z-auto lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none lg:backdrop-blur-none">
                                <button type="submit" data-checkout-submit class="mx-auto flex min-h-[56px] w-full max-w-6xl items-center justify-center gap-2 rounded-xl bg-kd-primary-soft px-4 py-3 text-base font-extrabold text-white shadow-md transition hover:opacity-90 active:scale-[0.98]">
                                    <span class="material-symbols-outlined">check_circle</span>
                                    Complete sale &middot; {{ number_format($cart['total'], 2) }} {{ $business->currency }}
                                </button>
                            </div>
                        </form>
                    </div>
                </section>
            </div>
        @endif
    </div>

    <template id="payment-row-template">
        <div data-payment-row class="grid grid-cols-[minmax(0,1fr)_44px] items-center gap-2 rounded-xl border border-kd-outline/25 bg-white p-2 sm:flex sm:flex-nowrap">
            <select name="payments[__INDEX__][method]" class="col-span-2 w-full min-w-0 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-2.5 py-2.5 text-sm font-semibold text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none sm:col-auto sm:w-auto sm:flex-none">
                @foreach ($methods as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <input name="payments[__INDEX__][amount]" type="number" step="0.01" min="0" inputmode="decimal" autocomplete="off" placeholder="Amount received" aria-label="Payment amount"
                   class="min-h-[48px] min-w-0 w-full flex-1 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2.5 text-base font-bold text-kd-on-surface focus:border-kd-primary-soft focus:bg-white focus:outline-none">
            <button type="button" data-remove-payment class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-kd-outline/30 text-kd-secondary-text hover:bg-red-50 hover:text-red-600" title="Remove payment row" aria-label="Remove payment row">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>
    </template>

    @if ($tenantContext->hasPermission('sales.discount'))
        <div id="pos-discount-modal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-kd-on-surface/50 p-4">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl">
                <h3 class="text-lg font-extrabold text-kd-on-surface">Apply Discount</h3>
                <div class="mt-4 space-y-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-kd-secondary-text">Discount Type</p>
                        <div class="mt-1 flex gap-2">
                            <button type="button" data-discount-modal-type="percent" class="flex-1 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-white">Percentage %</button>
                            <button type="button" data-discount-modal-type="amount" class="flex-1 rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-white">Amount {{ $business->currency }}</button>
                        </div>
                    </div>
                    <div>
                        <label class="text-xs font-bold uppercase tracking-wide text-kd-secondary-text">Discount Value</label>
                        <input id="pos-discount-modal-value" type="number" step="0.01" min="0" inputmode="decimal" class="mt-1 w-full rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-bold text-kd-on-surface focus:border-kd-primary-soft focus:outline-none" placeholder="Enter value">
                        <p id="pos-discount-modal-calc" class="mt-1 text-xs font-semibold text-kd-secondary-text"></p>
                    </div>
                </div>
                <div class="mt-5 flex gap-2">
                    <button type="button" id="pos-discount-modal-cancel" class="flex-1 rounded-lg border border-kd-outline/30 bg-white px-3 py-2 text-sm font-bold text-kd-on-surface hover:bg-kd-surface-low">Cancel</button>
                    <button type="button" id="pos-discount-modal-apply" class="flex-1 rounded-lg bg-kd-primary-soft px-3 py-2 text-sm font-bold text-white shadow-md hover:opacity-90">Apply Discount</button>
                </div>
                <button type="button" id="pos-discount-modal-remove" class="mt-3 w-full text-center text-xs font-bold text-red-600 hover:underline">Remove discount</button>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            const payments = document.getElementById('payment-rows');
            const template = document.getElementById('payment-row-template');
            const addBtn = document.getElementById('add-payment');
            let next = {{ count(old('payments', [1])) }};
            const totalPayable = {{ json_encode((float) $cart['total']) }};
            const receivedEl = document.getElementById('total-received');
            const remainingEl = document.getElementById('remaining-balance');
            const changeEl = document.getElementById('change-return');

            function rows() {
                return payments ? Array.from(payments.querySelectorAll('[data-payment-row]')) : [];
            }
            function rowMethod(row) {
                const select = row.querySelector('select[name^="payments["][name$="][method]"]');
                return select ? select.value : 'cash';
            }
            function rowAmountInput(row) {
                return row.querySelector('input[name^="payments["][name$="][amount]"]');
            }
            function rowAmount(row) {
                const input = rowAmountInput(row);
                const value = input ? parseFloat(input.value) : 0;
                return Number.isFinite(value) && value > 0 ? value : 0;
            }
            function otherRowsTotal(excludeRow) {
                return rows().reduce(function (sum, row) {
                    return row === excludeRow ? sum : sum + rowAmount(row);
                }, 0);
            }
            function showPaymentMessage(message, isError) {
                let box = document.getElementById('payment-message');
                if (! box) {
                    box = document.createElement('div');
                    box.id = 'payment-message';
                    box.setAttribute('role', 'status');
                    document.body.appendChild(box);
                }
                box.textContent = message;
                box.className = 'fixed left-1/2 top-4 z-[120] flex -translate-x-1/2 items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold shadow-lg ' + (isError ? 'bg-red-600 text-white' : 'bg-emerald-600 text-white');
                clearTimeout(window.__paymentMsgTimer);
                window.__paymentMsgTimer = setTimeout(function () { box.remove(); }, 3500);
            }

            function syncMethodCards() {
                const firstRow = payments ? payments.querySelector('[data-payment-row]') : null;
                const current = firstRow ? rowMethod(firstRow) : '';
                document.querySelectorAll('.payment-btn').forEach(function (btn) {
                    const active = btn.getAttribute('data-payment-method') === current;
                    btn.classList.toggle('border-kd-primary-soft', active);
                    btn.classList.toggle('bg-kd-primary-soft/10', active);
                    btn.classList.toggle('text-kd-primary', active);
                    btn.classList.toggle('border-kd-outline/25', ! active);
                    btn.classList.toggle('text-kd-secondary-text', ! active);
                    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
            }

            // Changing the method never auto-fills the amount.
            // Keep a manual amount only when it is valid for the new method.
            // Non-cash payments cannot be more than the amount still due (no card change).
            function keepValidAmount(row) {
                const input = rowAmountInput(row);
                if (! input) return;
                const value = parseFloat(input.value);
                if (! (value > 0)) return;
                if (rowMethod(row) === 'cash') return;
                const dueForRow = Math.max(totalPayable - otherRowsTotal(row), 0);
                if (value > dueForRow + 0.0001) {
                    input.value = '';
                }
            }

            function recalc() {
                let cashReceived = 0;
                let nonCashReceived = 0;
                rows().forEach(function (row) {
                    const value = rowAmount(row);
                    if (rowMethod(row) === 'cash') cashReceived += value;
                    else nonCashReceived += value;
                });
                const received = cashReceived + nonCashReceived;
                // Change comes from cash only. Card and other methods apply up to the due amount.
                const dueForCash = Math.max(totalPayable - nonCashReceived, 0);
                const cashApplied = Math.min(cashReceived, dueForCash);
                const change = Math.max(cashReceived - cashApplied, 0);
                const remaining = Math.max(totalPayable - received, 0);
                if (receivedEl) receivedEl.textContent = received.toFixed(2);
                if (remainingEl) remainingEl.textContent = remaining.toFixed(2);
                if (changeEl) changeEl.textContent = change.toFixed(2);
            }

            function applyMethodToFirstRow(method) {
                if (! payments) return;
                const firstRow = payments.querySelector('[data-payment-row]');
                if (! firstRow) return;
                const select = firstRow.querySelector('select[name^="payments["][name$="][method]"]');
                if (! select) return;
                select.value = method;
                keepValidAmount(firstRow);
                syncMethodCards();
                recalc();
            }

            document.querySelectorAll('.payment-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    applyMethodToFirstRow(btn.getAttribute('data-payment-method'));
                });
            });

            if (payments && template && addBtn) {
                addBtn.addEventListener('click', function () {
                    payments.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(next)));
                    next += 1;
                    const newRow = payments.querySelector('[data-payment-row]:last-child');
                    // Each split payment amount starts empty until the cashier enters it.
                    if (newRow) {
                        const input = rowAmountInput(newRow);
                        if (input) input.value = '';
                    }
                    syncMethodCards();
                    recalc();
                });

                payments.addEventListener('click', function (event) {
                    const btn = event.target.closest('[data-remove-payment]');
                    if (! btn) return;
                    if (rows().length > 1) {
                        btn.closest('[data-payment-row]').remove();
                        syncMethodCards();
                        recalc();
                    }
                });

                payments.addEventListener('change', function (event) {
                    const target = event.target;
                    if (! target || ! target.matches) return;
                    if (target.name && target.name.endsWith('][method]')) {
                        const row = target.closest('[data-payment-row]');
                        if (row) keepValidAmount(row);
                        syncMethodCards();
                        recalc();
                        return;
                    }
                    if (target.name && target.name.endsWith('][amount]')) {
                        const row = target.closest('[data-payment-row]');
                        if (row) keepValidAmount(row);
                        recalc();
                    }
                });
            }

            const checkoutForm = document.getElementById('checkout-form');
            if (checkoutForm) {
                // Enter in a payment field completes the sale, like the Complete Sale button.
                checkoutForm.addEventListener('keydown', function (event) {
                    if (event.key !== 'Enter' || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) return;
                    const target = event.target;
                    if (! target || ! target.matches) return;
                    if (target.tagName === 'TEXTAREA' || target.tagName === 'BUTTON' || target.tagName === 'SELECT') return;
                    event.preventDefault();
                    if (typeof checkoutForm.requestSubmit === 'function') {
                        checkoutForm.requestSubmit();
                    } else {
                        checkoutForm.submit();
                    }
                });
                checkoutForm.addEventListener('submit', function (event) {
                    if (checkoutForm.dataset.submitting === '1') {
                        event.preventDefault();
                        return;
                    }
                    checkoutForm.dataset.submitting = '1';
                    const btn = checkoutForm.querySelector('[data-checkout-submit]');
                    if (btn) {
                        btn.disabled = true;
                        btn.textContent = 'Saving sale...';
                    }
                });
            }

            document.addEventListener('input', function (event) {
                if (event.target && event.target.name && event.target.name.indexOf('payments[') === 0) {
                    recalc();
                }
            });

            document.querySelectorAll('[data-quick-amount]').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (! payments) return;
                    // Quick amounts are cash helpers. They never change the selected method.
                    const cashRow = rows().find(function (row) { return rowMethod(row) === 'cash'; });
                    if (! cashRow) {
                        showPaymentMessage('Quick amounts are for cash payments. Enter the amount by hand.', true);
                        return;
                    }
                    const input = rowAmountInput(cashRow);
                    if (! input) return;
                    const value = button.getAttribute('data-quick-amount');
                    input.value = value === 'exact' ? totalPayable.toFixed(2) : value;
                    keepValidAmount(cashRow);
                    recalc();
                });
            });

            syncMethodCards();
            recalc();
        })();

        (function () {
            const modal = document.getElementById('pos-discount-modal');
            const btn = document.getElementById('pos-payment-discount-edit');
            if (!modal || !btn) return;
            const valueInput = document.getElementById('pos-discount-modal-value');
            const calc = document.getElementById('pos-discount-modal-calc');
            const applyBtn = document.getElementById('pos-discount-modal-apply');
            const cancelBtn = document.getElementById('pos-discount-modal-cancel');
            const removeBtn = document.getElementById('pos-discount-modal-remove');
            let type = 'percent';
            function setType(t) {
                type = t;
                modal.querySelectorAll('[data-discount-modal-type]').forEach(function (b) {
                    const selected = b.getAttribute('data-discount-modal-type') === t;
                    b.classList.toggle('bg-kd-primary-soft', selected);
                    b.classList.toggle('text-white', selected);
                    b.classList.toggle('bg-kd-surface-low', !selected);
                    b.classList.toggle('text-kd-on-surface', !selected);
                });
            }
            function openModal() { modal.classList.remove('hidden'); modal.classList.add('flex'); valueInput.value = ''; setType('percent'); }
            function closeModal() { modal.classList.add('hidden'); modal.classList.remove('flex'); }
            btn.addEventListener('click', openModal);
            cancelBtn.addEventListener('click', closeModal);
            modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
            modal.querySelectorAll('[data-discount-modal-type]').forEach(function (b) {
                b.addEventListener('click', function () { setType(b.getAttribute('data-discount-modal-type')); });
            });
            valueInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); applyBtn.click(); }
            });
            applyBtn.addEventListener('click', async function () {
                const val = parseFloat(valueInput.value);
                if (!Number.isFinite(val) || val < 0) { alert('Enter a valid discount value.'); return; }
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch('{{ route('pos.cart.discount') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                    body: new URLSearchParams({ _token: token, type: type, value: val })
                });
                if (!res.ok) { alert('Could not apply discount.'); return; }
                closeModal();
                window.location.reload();
            });
            removeBtn.addEventListener('click', async function () {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch('{{ route('pos.cart.discount.clear') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                    body: new URLSearchParams({ _token: token })
                });
                if (!res.ok) { alert('Could not remove discount.'); return; }
                closeModal();
                window.location.reload();
            });
        })();
    </script>
@endpush
