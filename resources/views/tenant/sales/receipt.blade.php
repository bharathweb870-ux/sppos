@php
    $money = fn ($value) => number_format((float) $value, 2);
    $receiptFormat = strtolower((string) ($posTemplate['receipt_format'] ?? '80mm'));
    $printWidth = match ($receiptFormat) {
        'a4' => '210mm',
        '58mm' => '58mm',
        default => '80mm',
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $sale->invoice_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: #0f172a; background: #f1f5f9; margin: 0; padding: 24px 12px; }
        .sheet { width: 100%; max-width: 360px; margin: 0 auto; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 4px rgba(15, 23, 42, .12); font-size: 12px; line-height: 1.5; }
        .center { text-align: center; }
        .muted { color: #64748b; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        h2 { font-size: 13px; margin: 14px 0 4px; border-top: 1px dashed #cbd5e1; padding-top: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-weight: 600; padding: 4px 0; border-bottom: 1px dashed #cbd5e1; }
        td { padding: 3px 0; vertical-align: top; }
        .right { text-align: right; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .total { font-weight: 700; font-size: 14px; border-top: 1px dashed #cbd5e1; margin-top: 6px; padding-top: 6px; }
        .actions { max-width: 360px; margin: 16px auto 0; display: flex; gap: 8px; justify-content: space-between; }
        .btn { font-family: system-ui, sans-serif; font-size: 13px; text-decoration: none; border-radius: 8px; padding: 8px 14px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; cursor: pointer; }
        .btn-dark { background: #0f172a; border-color: #0f172a; color: #fff; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; border-radius: 0; max-width: none; width: {{ $printWidth }}; padding: 4mm; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="center">
            <h1>{{ $business->name }}</h1>
            @if ($sale->branch)
                <div>{{ $sale->branch->name }}</div>
                @if ($sale->branch->address)<div class="muted">{{ $sale->branch->address }}</div>@endif
                @if ($sale->branch->phone)<div class="muted">{{ $sale->branch->phone }}</div>@endif
            @endif
            @if ($business->mobile)<div class="muted">{{ $business->mobile }}</div>@endif
        </div>

        <h2>Receipt {{ $sale->invoice_number }}</h2>
        <div class="row"><span>Date</span><span>{{ $sale->sold_at?->format('Y-m-d H:i') }}</span></div>
        <div class="row"><span>Cashier</span><span>{{ $sale->user?->name }}</span></div>
        <div class="row"><span>Customer</span><span>{{ $sale->customer?->name ?? 'Walk-in' }}</span></div>
        @if ($sale->order_type)
            <div class="row"><span>Order type</span><span>{{ ucfirst(str_replace('_', ' ', $sale->order_type)) }}</span></div>
        @endif
        @if ($sale->restaurantTable)
            <div class="row"><span>Table</span><span>{{ $sale->restaurantTable->name }}</span></div>
        @endif
        @if ($sale->waiter)
            <div class="row"><span>Waiter</span><span>{{ $sale->waiter->name }}</span></div>
        @endif
        @if ($sale->kitchenOrder)
            <div class="row"><span>Order #</span><span>{{ $sale->kitchenOrder->order_number ?: '#'.$sale->kitchenOrder->id }}</span></div>
        @endif

        <table style="margin-top: 10px;">
            <thead>
                <tr>
                    <th>Item</th>
                    <th class="right">Qty</th>
                    <th class="right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sale->items as $item)
                    <tr>
                        <td>
                            {{ $item->product_name }}
                            @foreach (($item->modifiers ?? []) as $modifier)
                                <div class="muted">+ {{ $modifier['option_name'] ?? '' }} {{ $money($modifier['price_adjustment'] ?? 0) }}</div>
                            @endforeach
                            <div class="muted">@ {{ $money($item->unit_price) }}@if ((float) $item->discount_amount > 0) &middot; disc -{{ $money($item->discount_amount) }}@endif @if ((float) $item->tax_amount > 0) &middot; tax {{ $money($item->tax_amount) }}@endif</div>
                        </td>
                        <td class="right">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }}</td>
                        <td class="right">{{ $money($item->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2>Totals</h2>
        <div class="row"><span>Subtotal</span><span>{{ $money($sale->subtotal) }}</span></div>
        @if ((float) $sale->discount_total > 0)
            <div class="row"><span>Discount</span><span>-{{ $money($sale->discount_total) }}</span></div>
        @endif
        @if ((float) $sale->tax_total > 0)
            <div class="row"><span>Tax</span><span>{{ $money($sale->tax_total) }}</span></div>
        @endif
        @if ((float) $sale->service_charge_amount > 0)
            <div class="row"><span>Service charge</span><span>{{ $money($sale->service_charge_amount) }}</span></div>
        @endif
        @if ((float) $sale->delivery_fee > 0)
            <div class="row"><span>Delivery fee</span><span>{{ $money($sale->delivery_fee) }}</span></div>
        @endif
        <div class="row total"><span>Total ({{ $business->currency }})</span><span>{{ $money($sale->total) }}</span></div>
        @foreach ($sale->payments as $payment)
            <div class="row"><span>Paid: {{ ucfirst(str_replace('_', ' ', $payment->method)) }}</span><span>{{ $money($payment->amount) }}</span></div>
        @endforeach
        @if ((float) $sale->due_total > 0)
            <div class="row"><span>Due</span><span>{{ $money($sale->due_total) }}</span></div>
        @endif
        @if (isset($sale->change_amount) && (float) $sale->change_amount > 0)
            <div class="row"><span>Change returned</span><span>{{ $money($sale->change_amount) }}</span></div>
        @endif
        @if ((float) $sale->refunded_total > 0)
            <div class="row"><span>Refunded</span><span>{{ $money($sale->refunded_total) }}</span></div>
        @endif

        @if ($settings?->receipt_footer)
            <p class="center muted" style="margin-top: 14px;">{{ $settings->receipt_footer }}</p>
        @else
            <p class="center muted" style="margin-top: 14px;">Thank you for your purchase.</p>
        @endif
    </div>

    <div class="actions">
        <a href="{{ route('pos.index') }}" class="btn btn-dark">New sale</a>
        <a href="{{ route('sales.show', $sale) }}" class="btn">Sale details</a>
        @if ($sale->kitchen_order_id)
            <a href="{{ route('restaurant.orders.kot', $sale->kitchen_order_id) }}" class="btn" target="_blank">Print KOT</a>
        @endif
        <button type="button" onclick="window.print()" class="btn">Print / Reprint</button>
        <button type="button" onclick="window.print()" class="btn">Download PDF</button>
    </div>

    @if (request()->boolean('print'))
        <script>
            (function () {
                var done = false;
                function printBill() {
                    if (done) return;
                    done = true;
                    window.print();
                }
                if (document.readyState === 'complete') {
                    setTimeout(printBill, 250);
                } else {
                    window.addEventListener('load', function () { setTimeout(printBill, 250); });
                }
            })();
        </script>
    @endif
</body>
</html>
