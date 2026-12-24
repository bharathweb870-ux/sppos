@extends('layouts.app')
@section('title', 'Register vehicle - '.$business->name)
@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="mb-4 text-2xl font-semibold text-slate-900">Register vehicle</h1>
    <form method="POST" action="{{ route('repair.vehicles.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        <div>
            <label class="block text-sm font-medium text-slate-700">Customer</label>
            <select name="customer_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">-- None --</option>
                @foreach ($customers as $c)
                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label class="block text-sm font-medium text-slate-700">Registration number *</label><input name="registration_number" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Make</label><input name="make" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Model</label><input name="model" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Year</label><input name="year" type="number" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Vehicle type</label><input name="vehicle_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Odometer</label><input name="odometer" type="number" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">VIN</label><input name="vin" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        <div><label class="block text-sm font-medium text-slate-700">Notes</label><textarea name="notes" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2"></textarea></div>
        <div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save</button><a href="{{ route('repair.vehicles.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a></div>
    </form>
</div>
@endsection
