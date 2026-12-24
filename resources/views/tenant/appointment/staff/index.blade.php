@extends('layouts.app')
@section('title', 'Appointment staff - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Appointment staff</h1>
@if ($tenantContext->hasPermission('appointment.staff.manage'))
<form method="POST" action="{{ route('appointment.staff.store') }}" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-5">
    @csrf
    <select name="user_id" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
        @foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
    </select>
    <input name="display_name" placeholder="Display name" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="color" placeholder="Color" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="skills" placeholder="Skills" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Add</button>
</form>
@endif
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Name</th><th class="px-4 py-3">Skills</th><th class="px-4 py-3">Active</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($staffs as $s)
                <tr><td class="px-4 py-3 font-medium text-slate-900">{{ $s->name }}</td><td class="px-4 py-3 text-slate-600">{{ $s->skills }}</td><td class="px-4 py-3 text-slate-600">{{ $s->is_active ? 'Yes' : 'No' }}</td></tr>
            @empty
                <tr><td colspan="3" class="px-4 py-8 text-center text-slate-500">No staff.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
