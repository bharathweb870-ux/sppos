@extends('layouts.app')
@section('title', 'New appointment - '.$business->name)
@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="mb-4 text-2xl font-semibold text-slate-900">Book appointment</h1>
    <form method="POST" action="{{ route('appointment.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Branch *</label>
                <select name="branch_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Staff *</label>
                <select name="appointment_staff_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach ($staffs as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Customer</label>
                <select name="customer_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Service</label>
                <select name="appointment_service_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($services as $s)<option value="{{ $s->id }}" data-duration="{{ $s->duration_minutes }}" data-price="{{ $s->price }}" data-deposit="{{ $s->deposit_amount }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label class="block text-sm font-medium text-slate-700">Start *</label><input name="start_at" type="datetime-local" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Duration (min)</label><input name="duration_minutes" type="number" value="30" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div><label class="block text-sm font-medium text-slate-700">Price</label><input name="price" type="number" step="0.01" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Deposit</label><input name="deposit_amount" type="number" step="0.01" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Paid</label><input name="paid_amount" type="number" step="0.01" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        <div><label class="block text-sm font-medium text-slate-700">Reminder (minutes before)</label><input name="reminder_minutes" type="number" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Notes</label><textarea name="notes" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2"></textarea></div>
        <div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Book</button><a href="{{ route('appointment.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a></div>
    </form>
</div>
@endsection
