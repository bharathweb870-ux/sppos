@extends('layouts.app')
@section('title', 'Edit repair job - '.$business->name)
@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="mb-4 text-2xl font-semibold text-slate-900">Edit repair job {{ $job->job_number }}</h1>
    <form method="POST" action="{{ route('repair.jobs.update', $job) }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @method('PUT')
        <div><label class="block text-sm font-medium text-slate-700">Diagnosis</label><textarea name="diagnosis" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="3">{{ old('diagnosis', $job->diagnosis) }}</textarea></div>
        <div><label class="block text-sm font-medium text-slate-700">Customer complaint</label><textarea name="customer_complaint" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('customer_complaint', $job->customer_complaint) }}</textarea></div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Technician</label>
                <select name="assigned_employee_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($employees as $e)
                        <option value="{{ $e->id }}" {{ old('assigned_employee_id', $job->assigned_employee_id) == $e->id ? 'selected' : '' }}>{{ $e->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Estimate status</label>
                <select name="estimate_status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (['pending','sent','approved','rejected'] as $s)
                        <option value="{{ $s }}" {{ old('estimate_status', $job->estimate_status) === $s ? 'selected' : '' }}>{{ $s }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label class="block text-sm font-medium text-slate-700">Warranty months</label><input name="warranty_months" type="number" value="{{ old('warranty_months', $job->warranty_months) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Additional charges</label><input name="additional_charges" type="number" step="0.01" value="{{ old('additional_charges', $job->additional_charges) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Discount</label><input name="discount_total" type="number" step="0.01" value="{{ old('discount_total', $job->discount_total) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        <div><label class="block text-sm font-medium text-slate-700">Notes</label><textarea name="notes" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('notes', $job->notes) }}</textarea></div>
        <div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save</button><a href="{{ route('repair.jobs.show', $job) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a></div>
    </form>
</div>
@endsection
