@extends('layouts.app')
@section('title', 'New repair job - '.$business->name)
@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="mb-4 text-2xl font-semibold text-slate-900">New repair job</h1>
    <form method="POST" action="{{ route('repair.jobs.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Branch *</label>
                <select name="branch_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Job type *</label>
                <select name="job_type" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="device">Device repair</option>
                    <option value="vehicle">Vehicle service</option>
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Device</label>
                <select name="repair_device_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($devices as $d)
                        <option value="{{ $d->id }}">{{ $d->device_type }} {{ $d->brand }} {{ $d->model }} ({{ $d->serial_imei }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Vehicle</label>
                <select name="vehicle_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($vehicles as $v)
                        <option value="{{ $v->id }}">{{ $v->registration_number }} {{ $v->make }} {{ $v->model }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Customer</label>
                <select name="customer_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Assigned technician</label>
                <select name="assigned_employee_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($employees as $e)
                        <option value="{{ $e->id }}">{{ $e->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div><label class="block text-sm font-medium text-slate-700">Customer complaint</label><textarea name="customer_complaint" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2"></textarea></div>
        <div><label class="block text-sm font-medium text-slate-700">Notes</label><input name="notes" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Warranty months</label><input name="warranty_months" type="number" value="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Create job</button><a href="{{ route('repair.jobs.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a></div>
    </form>
</div>
@endsection
