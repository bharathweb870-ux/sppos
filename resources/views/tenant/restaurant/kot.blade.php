<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KOT {{ $ticket?->ticket_number ?? ($order->order_number ?: '#'.$order->id) }} - {{ $business->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f1f5f9;
            color: #0f172a;
            font-family: "Courier New", Courier, monospace;
            font-size: 12px;
            line-height: 1.35;
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: center;
            padding: 12px;
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            font-family: system-ui, sans-serif;
        }
        .toolbar a, .toolbar button {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
            padding: 7px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            cursor: pointer;
        }
        .toolbar button.primary { background: #0f172a; color: #fff; border-color: #0f172a; }
        .ticket {
            width: {{ $width }}mm;
            max-width: calc(100% - 16px);
            margin: 16px auto;
            background: #fff;
            padding: 3mm;
            box-shadow: 0 1px 4px rgba(15, 23, 42, .12);
        }
        .center { text-align: center; }
        .title { font-size: 15px; font-weight: 700; letter-spacing: 1px; }
        .muted { color: #475569; }
        .line { border-top: 1px dashed #0f172a; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 2px 0; text-align: left; vertical-align: top; }
        th { font-size: 10px; text-transform: uppercase; border-bottom: 1px solid #0f172a; }
        .qty { width: 28px; font-weight: 700; }
        .meta { display: flex; justify-content: space-between; gap: 6px; }
        .notes { margin-top: 4px; white-space: pre-wrap; word-break: break-word; }
        .small { font-size: 10px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .ticket { margin: 0 auto; box-shadow: none; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('restaurant.index') }}">&larr; Back to restaurant</a>
        <a href="{{ route('restaurant.orders.kot', ['order' => $order, 'width' => 58]) }}">58mm</a>
        <a href="{{ route('restaurant.orders.kot', ['order' => $order, 'width' => 80]) }}">80mm</a>
        <button type="button" class="primary" onclick="window.print()">Print KOT</button>
    </div>

    <div class="ticket">
        <div class="center">
            <div class="title">KITCHEN ORDER TICKET</div>
            <div>{{ $business->name }}</div>
            <div class="muted">{{ $order->branch?->name }}</div>
        </div>

        <div class="line"></div>

        <div class="meta"><span>KOT #</span><span>{{ $ticket?->ticket_number ?? ($order->order_number ?: 'KOT #'.$order->id) }}</span></div>
        <div class="meta"><span>Order #</span><span>{{ $order->order_number ?: '#'.$order->id }}</span></div>
        <div class="meta"><span>Date</span><span>{{ $order->created_at?->format('Y-m-d H:i') }}</span></div>
        @if ($order->sale)
            <div class="meta"><span>Invoice</span><span>{{ $order->sale->invoice_number }}</span></div>
        @endif
        <div class="meta"><span>Type</span><span>{{ strtoupper(str_replace('_', ' ', $order->order_type ?? 'dine_in')) }}</span></div>
        <div class="meta"><span>Table</span><span>{{ $order->table?->name ?? 'No table' }}</span></div>
        @if ($order->waiter)
            <div class="meta"><span>Waiter / Cashier</span><span>{{ $order->waiter->name }}</span></div>
        @endif
        @if ($order->customer_name)
            <div class="meta"><span>Customer</span><span>{{ $order->customer_name }}</span></div>
        @endif
        @if ($order->customer_phone)
            <div class="meta"><span>Phone</span><span>{{ $order->customer_phone }}</span></div>
        @endif
        @if ($order->delivery_address)
            <div class="small">Address: {{ $order->delivery_address }}</div>
        @endif

        <div class="line"></div>

        <table>
            <thead>
                <tr>
                    <th>Qty</th>
                    <th>Item</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($itemLines as $item)
                    <tr>
                        <td class="qty">{{ rtrim(rtrim(number_format((float) $item['quantity'], 3, '.', ''), '0'), '.') }}</td>
                        <td>
                            {{ $item['name'] }}
                            @if (! empty($item['unit']))
                                <span class="muted">({{ $item['unit'] }})</span>
                            @endif
                            @foreach (($item['modifiers'] ?? []) as $modifier)
                                <div class="small muted">+ {{ $modifier['option_name'] ?? '' }}</div>
                            @endforeach
                            @if (! empty($item['notes']))
                                <div class="small muted">{{ $item['notes'] }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="2">No items recorded.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($order->notes)
            <div class="line"></div>
            <div><strong>Notes</strong></div>
            <div class="notes">{{ $order->notes }}</div>
        @endif

        <div class="line"></div>
        <div class="small center">Printed {{ $order->kot_printed_at?->format('Y-m-d H:i') ?? now()->format('Y-m-d H:i') }} &middot; {{ $width }}mm</div>
    </div>
</body>
</html>
