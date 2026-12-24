@extends('layouts.app')
@section('title', ($job ? 'Edit' : 'New').' job - '.$business->name)
@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="mb-4 text-2xl font-semibold text-slate-900">{{ $job ? 'Edit job' : 'New service job' }}</h1>
    <form method="POST" action="{{ $job ? route('service.jobs.update', $job) : route('service.jobs.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($job) @method('PUT') @endif
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Branch *</label>
                <select name="branch_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" {{ old('branch_id', $job->branch_id ?? '') == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Job type *</label>
                <select name="job_type" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="service" {{ old('job_type', $job->job_type ?? 'service') === 'service' ? 'selected' : '' }}>Service</option>
                    <option value="cleaning" {{ old('job_type', $job->job_type ?? '') === 'cleaning' ? 'selected' : '' }}>Cleaning</option>
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Customer</label>
                <select name="customer_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($customers as $c)
                        <option value="{{ $c->id }}" {{ old('customer_id', $job->customer_id ?? '') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Service</label>
                <select name="service_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($services as $s)
                        <option value="{{ $s->id }}" {{ old('service_id', $job->service_id ?? '') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div><label class="block text-sm font-medium text-slate-700">Description</label><textarea name="description" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('description', $job->description ?? '') }}</textarea></div>
        <div><label class="block text-sm font-medium text-slate-700">Address / site</label><textarea name="address" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('address', $job->address ?? '') }}</textarea></div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
                <label class="block text-sm font-medium text-slate-700">Priority</label>
                <select name="priority" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (['low','normal','high','urgent'] as $p)
                        <option value="{{ $p }}" {{ old('priority', $job->priority ?? 'normal') === $p ? 'selected' : '' }}>{{ $p }}</option>
                    @endforeach
                </select>
            </div>
            <div><label class="block text-sm font-medium text-slate-700">Scheduled at</label><input name="scheduled_at" type="datetime-local" value="{{ old('scheduled_at', $job?->scheduled_at?->format('Y-m-d\TH:i')) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Assigned employee</label>
                <select name="assigned_employee_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">-- None --</option>
                    @foreach ($employees as $e)
                        <option value="{{ $e->id }}" {{ old('assigned_employee_id', $job->assigned_employee_id ?? '') == $e->id ? 'selected' : '' }}>{{ $e->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label class="block text-sm font-medium text-slate-700">Estimated cost</label><input name="estimated_cost" type="number" step="0.01" value="{{ old('estimated_cost', $job->estimated_cost ?? 0) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Notes</label><input name="notes" value="{{ old('notes', $job->notes ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>

        @if (!$job)
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
            <h3 class="mb-2 text-sm font-semibold text-slate-700">Cleaning details (only for cleaning jobs)</h3>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div><label class="block text-sm font-medium text-slate-700">Cleaning type</label><input name="cleaning_job_type" value="{{ old('cleaning_job_type') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div><label class="block text-sm font-medium text-slate-700">Site name</label><input name="site_name" value="{{ old('site_name') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div class="col-span-2"><label class="block text-sm font-medium text-slate-700">Site address</label><textarea name="site_address" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('site_address') }}</textarea></div>
                <div><label class="block text-sm font-medium text-slate-700">Property type</label><input name="property_type" value="{{ old('property_type') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div><label class="block text-sm font-medium text-slate-700">Area size</label><input name="area_size" type="number" step="0.01" value="{{ old('area_size') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Team lead</label>
                    <select name="team_lead_employee_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">-- None --</option>
                        @foreach ($employees as $e)
                            <option value="{{ $e->id }}">{{ $e->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Recurring</label>
                    <select name="recurring_rule" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @foreach (['none','daily','weekly','monthly'] as $r)
                            <option value="{{ $r }}">{{ $r }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        @endif

        @if ($job)
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><label class="block text-sm font-medium text-slate-700">Additional charges</label><input name="additional_charges" type="number" step="0.01" value="{{ old('additional_charges', $job->additional_charges) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Discount total</label><input name="discount_total" type="number" step="0.01" value="{{ old('discount_total', $job->discount_total) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        @endif

        <div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save</button><a href="{{ $job ? route('service.jobs.show', $job) : route('service.jobs.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a></div>
    </form>
</div>
@endsection
