<div class="rounded-lg border border-slate-200 bg-white p-3 shadow-sm">
    <div class="flex items-center justify-between gap-2">
        <div>
            <div class="font-semibold text-slate-900">{{ $ticket->ticket_number }}</div>
            <div class="text-xs text-slate-500">
                {{ $ticket->table_name ?: 'No table' }} · {{ ucfirst(str_replace('_', ' ', $ticket->order_type ?: 'dine_in')) }}
                @if ($ticket->waiter_name) · {{ $ticket->waiter_name }} @endif
            </div>
        </div>
        <div class="text-xs text-slate-500">{{ $ticket->created_at?->format('H:i') }}</div>
    </div>
    <ul class="mt-2 space-y-1 text-sm">
        @foreach ($ticket->items as $item)
            <li class="flex items-center justify-between gap-2">
                <span>{{ (float) $item->quantity }} {{ $item->unit }} {{ $item->product_name }}</span>
                @if ($item->status !== 'ready' && $item->status !== 'served' && $item->status !== 'cancelled')
                    <form method="POST" action="{{ route('restaurant.kitchen.items.ready', [$ticket, $item->id]) }}">
                        @csrf
                        <button class="text-xs text-emerald-600 hover:underline">Ready</button>
                    </form>
                @else
                    <span class="text-xs text-slate-500">{{ ucfirst($item->status) }}</span>
                @endif
            </li>
            @foreach ((array) $item->modifiers as $modifier)
                <li class="ml-4 text-xs text-slate-500">+ {{ $modifier['option_name'] }}</li>
            @endforeach
            @if ($item->notes)
                <li class="ml-4 text-xs italic text-slate-500">{{ $item->notes }}</li>
            @endif
        @endforeach
    </ul>
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach (['accept' => 'Accept', 'prepare' => 'Start', 'ready' => 'Ready', 'serve' => 'Serve'] as $action => $label)
            <form method="POST" action="{{ route('restaurant.kitchen.tickets.transition', [$ticket, $action]) }}">
                @csrf
                <button class="rounded border border-slate-300 px-2 py-1 text-xs">{{ $label }}</button>
            </form>
        @endforeach
        <form method="POST" action="{{ route('restaurant.kitchen.tickets.transition', [$ticket, 'cancel']) }}">
            @csrf
            <input type="hidden" name="reason" value="Cancelled in kitchen">
            <button class="rounded border border-rose-300 px-2 py-1 text-xs text-rose-700">Cancel</button>
        </form>
    </div>
</div>