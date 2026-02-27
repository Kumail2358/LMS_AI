@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
<div class="max-w-2xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-black text-slate-900">Notifications</h2>
        @if($notifications->where('read_at', null)->count() > 0)
        <form method="POST" action="{{ route('communications.notifications.read-all') }}">
            @csrf
            <button type="submit" class="text-xs text-primary font-bold hover:underline">Mark all read</button>
        </form>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        @forelse($notifications as $notif)
        @php
        $isUnread = !$notif->read_at;
        $typeIcons = ['info'=>'info','warning'=>'warning','success'=>'check_circle','error'=>'error'];
        $typeColors = ['info'=>'text-blue-600 bg-blue-50','warning'=>'text-amber-600 bg-amber-50','success'=>'text-emerald-600 bg-emerald-50','error'=>'text-red-600 bg-red-50'];
        $icon  = $typeIcons[$notif->type ?? 'info']  ?? 'notifications';
        $color = $typeColors[$notif->type ?? 'info'] ?? 'text-primary bg-primary/10';
        @endphp
        <div class="flex items-start gap-4 px-5 py-4 border-b border-slate-50 last:border-b-0 {{ $isUnread ? 'bg-primary/5' : '' }} hover:bg-slate-50 transition-colors">
            <div class="size-9 rounded-lg {{ $color }} flex items-center justify-center flex-shrink-0 mt-0.5">
                <span class="material-symbols-outlined" style="font-size:17px">{{ $icon }}</span>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-bold text-slate-900 {{ $isUnread ? 'text-primary' : '' }}">{{ $notif->title }}</p>
                <p class="text-xs text-slate-600 mt-0.5">{{ $notif->message }}</p>
                <p class="text-[10px] text-slate-400 mt-1">{{ $notif->created_at->diffForHumans() }}</p>
            </div>
            @if($isUnread)
            <div class="size-2 rounded-full bg-primary mt-2 flex-shrink-0"></div>
            @endif
        </div>
        @empty
        <div class="text-center py-12 text-slate-400">
            <span class="material-symbols-outlined" style="font-size:48px">notifications_none</span>
            <p class="mt-2">No notifications.</p>
        </div>
        @endforelse
    </div>

    @if($notifications instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div>{{ $notifications->links() }}</div>
    @endif
</div>
@endsection
