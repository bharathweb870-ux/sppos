@extends('layouts.app')

@section('title', 'Alerts & notifications - '.$business->name)

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Alerts & notifications</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $unreadCount }} unread alert{{ $unreadCount === 1 ? '' : 's' }} for your branches.</p>
        </div>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Mark all as read</button>
            </form>
        @endif
    </div>

    <div class="space-y-3">
        @forelse ($notifications as $notification)
            <div class="rounded-2xl border {{ $notification->isRead() ? 'border-slate-200 bg-white' : 'border-blue-200 bg-blue-50/50' }} p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="inline-block h-2 w-2 rounded-full {{ $notification->isRead() ? 'bg-slate-300' : 'bg-blue-600' }}"></span>
                            <p class="font-semibold text-slate-900">{{ $notification->title }}</p>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">{{ $notification->message }}</p>
                        <p class="mt-2 text-xs text-slate-400">{{ $notification->created_at?->format('Y-m-d H:i') }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        @if ($notification->action_url)
                            <a href="{{ $notification->action_url }}" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-700">Open</a>
                        @endif
                        @if (! $notification->isRead())
                            <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                @csrf
                                <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">Mark read</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
                No alerts right now. Low stock, customer balances, pending purchase orders and expiring batches will appear here.
            </div>
        @endforelse
    </div>
@endsection
