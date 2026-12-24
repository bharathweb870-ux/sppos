@extends('layouts.pos')

@section('title', 'Payment - '.$business->name)

@section('content')
    @php
        $template = $posTemplate ?? ['name' => 'General POS', 'layout_key' => 'standard_grid', 'inventory_mode' => 'standard', 'is_fallback' => false];
        $layoutKey = $template['layout_key'] ?? 'standard_grid';
        $notePlaceholder = match (true) {
            ($restaurantEnabled ?? false) => 'Kitchen / order note (optional)',
            $layoutKey === 'bulk_grid' => 'Wholesale reference / dispatch note (optional)',
            $layoutKey === 'service_jobs' => 'Service job / staff note (optional)',
            $layoutKey === 'rental_assets' => 'Rental period / asset note (optional)',
            default => 'Sale note (optional)',
        };
    @endphp
    <div class="mx-auto w-full max-w-3xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-semibold text-slate-900 sm:text-2xl">Payment</h1>
            <div class="flex items-center gap-2">
                <span class="rounded-full bg-[#0D1B6F] px-3 py-1 text-xs font-semibold text-white">POS template: {{ $template['name'] }}</span>
                <a href="{{ route('pos.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Back to POS</a>
            </div>
        </div>

        @if ($cart['lines'] === [])
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
                The cart is empty.
            </div>
        @else
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Order summary</h2>
                <p class="mt-1 text-sm text-slate-500">Customer: {{ $customer?->name ?? 'Walk-in customer' }}</p>

                <div class="mt-3 space-y-2">
                    @foreach ($cart['lines'] as $line)
                        <div class="flex items-start justify-between gap-2 text-sm">
                            <span class="min-w-0 break-words text-slate-700">{{ $line['name'] }} &times; {{ rtrim(rtrim(number_format($line['quantity'], 3, '.', ''), '0'), '.') }}</span>
                            <span class="shrink-0 font-medium text-slate-900">{{ number_format($line['line_total'], 2) }}</span>
                        </div>
                    @endforeach
                </div>

                <dl class="mt-4 space-y-1 border-t border-slate-100 pt-3 text-sm">
                    <div class="flex justify-between text-slate-600"><dt>Subtotal</dt><dd>{{ number_format($cart['subtotal'], 2) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>Discount</dt><dd>-{{ number_format($cart['discount_total'], 2) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>Tax</dt><dd>{{ number_format($cart['tax_total'], 2) }}</dd></div>
                    <div class="flex justify-between pt-1 text-base font-semibold text-slate-900"><dt>Total</dt><dd>{{ number_format($cart['total'], 2) }} {{ $business->currency }}</dd></div>
                </dl>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Payment</h2>

                <form id="checkout-form" method="POST" action="{{ route('pos.checkout') }}" class="mt-3 space-y-3">
                    @csrf
                    @php
                        $paymentRows = old('payments', [['method' => 'cash', 'amount' => number_format($cart['total'], 2, '.', '')]]);
                    @endphp

                    @if ($restaurantEnabled ?? false)
                        <div class="grid gap-2 sm:grid-cols-2">
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Order type</label>
                                @php $sessionOrderType = session('pos_order_type', 'dine_in'); @endphp
                                <select name="order_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                                    <option value="dine_in" @selected($sessionOrderType === 'dine_in')>Dine in</option>
                                    <option value="takeaway" @selected($sessionOrderType === 'takeaway')>Takeaway</option>
                                    <option value="delivery" @selected($sessionOrderType === 'delivery')>Delivery</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Table</label>
                                @php $sessionTableId = session('pos_restaurant_table_id'); @endphp
                                <select name="restaurant_table_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                                    <option value="">No table</option>
                                    @foreach ($restaurantTables as $table)
                                        <option value="{{ $table->id }}" @selected((string) $sessionTableId === (string) $table->id)>{{ $table->name }} ({{ $table->capacity }} seats)</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endif

                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                        <div class="flex justify-between"><span>Total payable</span><span id="total-payable" class="font-semibold">{{ number_format($cart['total'], 2, '.', '') }}</span></div>
                        <div class="flex justify-between"><span>Total received</span><span id="total-received" class="font-semibold">0.00</span></div>
                        <div class="flex justify-between"><span>Remaining balance</span><span id="remaining-balance" class="font-semibold">{{ number_format($cart['total'], 2, '.', '') }}</span></div>
                        <div class="flex justify-between text-emerald-700"><span>Change to return</span><span id="change-return" class="font-semibold">0.00</span></div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button type="button" data-quick-amount="exact" class="min-h-[44px] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Exact</button>
                        <button type="button" data-quick-amount="100" class="min-h-[44px] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">100</button>
                        <button type="button" data-quick-amount="500" class="min-h-[44px] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">500</button>
                        <button type="button" data-quick-amount="1000" class="min-h-[44px] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">1000</button>
                    </div>

                    <div id="payment-rows" class="space-y-2">
                        @foreach ($paymentRows as $index => $row)
                            <div data-payment-row class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                                <select name="payments[{{ $index }}][method]" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-2 py-2 text-sm focus:border-slate-900 focus:outline-none sm:w-auto sm:flex-none">
                                    @foreach ($methods as $value => $label)
                                        <option value="{{ $value }}" @selected(($row['method'] ?? 'cash') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <input name="payments[{{ $index }}][amount]" type="number" step="0.01" min="0"
                                       value="{{ $row['amount'] ?? '' }}" placeholder="Amount"
                                       class="min-w-0 w-full flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                                <button type="button" data-remove-payment class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 text-base text-slate-500 hover:bg-slate-50" title="Remove payment row" aria-label="Remove payment row">&times;</button>
                            </div>
                        @endforeach
                    </div>

                    <button type="button" id="add-payment" class="text-sm font-medium text-slate-700 hover:underline">+ Add payment method (split payment)</button>

                    <textarea name="note" rows="2" placeholder="{{ $notePlaceholder }}" maxlength="500"
                              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">{{ old('note') }}</textarea>

                    <button type="submit" data-checkout-submit class="min-h-[48px] w-full rounded-lg bg-emerald-600 px-4 py-3 text-base font-semibold text-white hover:bg-emerald-700">
                        Complete sale &middot; {{ number_format($cart['total'], 2) }} {{ $business->currency }}
                    </button>
                </form>
            </div>
        @endif
    </div>

    <template id="payment-row-template">
        <div data-payment-row class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
            <select name="payments[__INDEX__][method]" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-2 py-2 text-sm focus:border-slate-900 focus:outline-none sm:w-auto sm:flex-none">
                @foreach ($methods as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <input name="payments[__INDEX__][amount]" type="number" step="0.01" min="0" placeholder="Amount"
                   class="min-w-0 w-full flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <button type="button" data-remove-payment class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 text-base text-slate-500 hover:bg-slate-50" title="Remove payment row" aria-label="Remove payment row">&times;</button>
        </div>
    </template>
@endsection

@push('scripts')
    <script>
        (function () {
            const payments = document.getElementById('payment-rows');
            const template = document.getElementById('payment-row-template');
            const addBtn = document.getElementById('add-payment');
            let next = {{ count(old('payments', [1])) }};

            if (payments && template && addBtn) {
                addBtn.addEventListener('click', function () {
                    payments.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(next)));
                    next += 1;
                });

                payments.addEventListener('click', function (event) {
                    const btn = event.target.closest('[data-remove-payment]');
                    if (!btn) return;
                    const rows = payments.querySelectorAll('[data-payment-row]');
                    if (rows.length > 1) btn.closest('[data-payment-row]').remove();
                });
            }

            const checkoutForm = document.getElementById('checkout-form');
            if (checkoutForm) {
                checkoutForm.addEventListener('submit', function () {
                    const btn = checkoutForm.querySelector('[data-checkout-submit]');
                    if (btn) {
                        setTimeout(function () { btn.disabled = true; btn.textContent = 'Saving sale...'; }, 0);
                    }
                });
            }

            const totalPayable = {{ json_encode((float) $cart['total']) }};
            const totalEl = document.getElementById('total-payable');
            const receivedEl = document.getElementById('total-received');
            const remainingEl = document.getElementById('remaining-balance');
            const changeEl = document.getElementById('change-return');

            function recalc() {
                let received = 0;
                document.querySelectorAll('input[name^="payments["][name$="][amount]"]').forEach(function (input) {
                    received += parseFloat(input.value || '0') || 0;
                });
                const remaining = Math.max(totalPayable - received, 0);
                const change = Math.max(received - totalPayable, 0);
                if (receivedEl) receivedEl.textContent = received.toFixed(2);
                if (remainingEl) remainingEl.textContent = remaining.toFixed(2);
                if (changeEl) changeEl.textContent = change.toFixed(2);
            }

            document.addEventListener('input', function (event) {
                if (event.target && event.target.name && event.target.name.indexOf('payments[') === 0) {
                    recalc();
                }
            });

            document.querySelectorAll('[data-quick-amount]').forEach(function (button) {
                button.addEventListener('click', function () {
                    const firstCashAmount = document.querySelector('input[name="payments[0][amount]"]');
                    if (!firstCashAmount) return;
                    const value = button.getAttribute('data-quick-amount');
                    if (value === 'exact') {
                        firstCashAmount.value = totalPayable.toFixed(2);
                    } else {
                        firstCashAmount.value = value;
                    }
                    recalc();
                });
            });

            recalc();
        })();
    </script>
@endpush