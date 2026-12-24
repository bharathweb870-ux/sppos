@extends('layouts.app')
@section('title', 'Industry modules - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Industry modules</h1>
<p class="mb-4 text-sm text-slate-500">Enable the modules that match your business type. Modules add specialised features on top of the core POS.</p>
<div class="grid gap-4 md:grid-cols-2">
@foreach ($modules as $m)
<div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">{{ $m['label'] }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $m['description'] }}</p>
        </div>
        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $m['enabled'] ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $m['enabled'] ? 'Enabled' : 'Disabled' }}</span>
    </div>
    <form method="POST" action="{{ route('modules.toggle', $m['key']) }}" class="mt-4">
        @csrf
        <input type="hidden" name="enable" value="{{ $m['enabled'] ? '0' : '1' }}">
        <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            {{ $m['enabled'] ? 'Disable' : 'Enable' }}
        </button>
    </form>
</div>
@endforeach
</div>
@endsection