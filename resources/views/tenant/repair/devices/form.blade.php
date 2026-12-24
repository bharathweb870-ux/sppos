@extends('layouts.app')
@section('title', ($device ? 'Edit' : 'New').' device - '.$business->name)
@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="mb-4 text-2xl font-semibold text-slate-900">{{ $device ? 'Edit device' : 'Register device' }}</h1>
    <form method="POST" action="{{ $device ? route('repair.devices.update', $device) : route('repair.devices.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($device) @method('PUT') @endif
        <div>
            <label class="block text-sm font-medium text-slate-700">Customer</label>
            <select name="customer_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">-- None --</option>
                @foreach ($customers as $c)
                    <option value="{{ $c->id }}" {{ old('customer_id', $device->customer_id ?? '') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label class="block text-sm font-medium text-slate-700">Device type *</label><input name="device_type" value="{{ old('device_type', $device->device_type ?? '') }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Brand</label><input name="brand" value="{{ old('brand', $device->brand ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Model</label><input name="model" value="{{ old('model', $device->model ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Serial/IMEI</label><input name="serial_imei" value="{{ old('serial_imei', $device->serial_imei ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Condition</label><input name="condition" value="{{ old('condition', $device->condition ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Expected completion</label><input name="expected_completion_at" type="date" value="{{ old('expected_completion_at', $device?->expected_completion_at?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        <div><label class="block text-sm font-medium text-slate-700">Accessories</label><input name="accessories" value="{{ old('accessories', $device->accessories ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Complaint</label><textarea name="complaint" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('complaint', $device->complaint ?? '') }}</textarea></div>
        <div><label class="block text-sm font-medium text-slate-700">Physical notes</label><textarea name="physical_notes" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('physical_notes', $device->physical_notes ?? '') }}</textarea></div>
        <div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save</button><a href="{{ route('repair.devices.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a></div>
    </form>
</div>
@endsection
