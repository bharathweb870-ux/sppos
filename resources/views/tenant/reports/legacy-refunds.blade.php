@extends('layouts.app')

@section('title', 'Legacy refunds - '.$business->name)

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Unreviewed legacy refunds</h1>
        <p class="mt-1 text-sm text-slate-500">Refunds whose sale items have no batch allocations.</p>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
        <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b border-slate-200 text-left">
                    <th class="py-2 pr-4">Refund ID</th>
                    <th class="py-2">Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($refunds as $refund)
                    <tr class="border-b border-slate-100">
                        <td class="py-2 pr-4">{{ $refund->id }}</td>
                        <td class="py-2">{{ optional($refund->refunded_at)->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2" class="py-4 text-slate-500">No legacy refunds.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>
@endsection