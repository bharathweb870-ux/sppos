@extends(app(\App\Tenancy\TenantContext::class)->isPosInterface() || session('pos_mode', false) ? 'layouts.pos' : 'layouts.app')

@section('title', 'Kitchen display')

@section('content')
<div class="space-y-4" x-data="kitchenDisplay()" x-init="init()">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-slate-900">Kitchen display system</h1>
        <div class="flex items-center gap-2">
            <label class="text-sm"><input type="checkbox" x-model="sound"> Sound</label>
            <label class="text-sm"><input type="checkbox" x-model="fullscreen" @change="toggleFullscreen()"> Full screen</label>
            <form method="GET" action="{{ route('restaurant.kitchen') }}">
                <select name="branch_id" class="rounded border border-slate-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($branch->id === $branchId)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</div>
    @endif

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4" id="kds-columns">
        @foreach (['pending', 'preparing', 'ready', 'served'] as $status)
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <h2 class="mb-2 font-semibold capitalize text-slate-900">{{ $status }}</h2>
                <div class="space-y-3" data-status="{{ $status }}">
                    @foreach ($tickets->where('status', $status) as $ticket)
                        @include('tenant.restaurant.partials.kitchen-ticket', ['ticket' => $ticket])
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>

<script>
function kitchenDisplay() {
    return {
        sound: false,
        fullscreen: false,
        lastCount: {{ $tickets->where('status', 'pending')->count() }},
        init() {
            setInterval(() => this.poll(), 5000);
        },
        async poll() {
            try {
                const response = await fetch('{{ route('restaurant.kitchen.poll') }}?branch_id={{ $branchId }}', { headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                const pending = (data.tickets || []).filter(t => t.status === 'pending').length;
                if (pending > this.lastCount && this.sound) {
                    this.beep();
                }
                this.lastCount = pending;
            } catch (e) {}
        },
        beep() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                osc.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.2);
            } catch (e) {}
        },
        toggleFullscreen() {
            if (this.fullscreen) document.documentElement.requestFullscreen?.();
            else document.exitFullscreen?.();
        }
    }
}
</script>
@endsection