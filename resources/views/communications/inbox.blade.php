@extends('layouts.app')
@section('title', 'Inbox')

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Messages</h2>
            @php $unread = $messages->where('read_at', null)->where('receiver_id', auth()->id())->count(); @endphp
            @if($unread > 0)
            <p class="text-sm text-primary font-bold">{{ $unread }} unread message(s)</p>
            @endif
        </div>
        <a href="{{ route('communications.compose') }}"
           class="flex items-center gap-2 px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined" style="font-size:16px">edit</span> Compose
        </a>
    </div>

    {{-- Message list --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        @forelse($messages as $msg)
        @php
        $isSent = $msg->sender_id === auth()->id();
        $other  = $isSent ? $msg->receiver : $msg->sender;
        $isUnread = !$isSent && !$msg->read_at;
        @endphp
        <a href="{{ route('communications.inbox.show', $msg) }}"
           class="flex items-center gap-4 px-5 py-4 border-b border-slate-50 last:border-b-0 hover:bg-slate-50 transition-colors {{ $isUnread ? 'bg-primary/5' : '' }}">
            <div class="size-10 rounded-full bg-primary flex items-center justify-center text-white text-sm font-bold flex-shrink-0">
                {{ strtoupper(substr($other->name ?? '?', 0, 1)) }}
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 justify-between flex-wrap">
                    <span class="text-sm font-bold text-slate-900 {{ $isUnread ? 'text-primary' : '' }}">
                        {{ $isSent ? 'To: ' : '' }}{{ $other->name ?? '(Deleted User)' }}
                    </span>
                    <span class="text-xs text-slate-400">{{ $msg->created_at->diffForHumans() }}</span>
                </div>
                <p class="text-sm text-slate-600 truncate mt-0.5">
                    {{ $isSent ? 'You: ' : '' }}<strong>{{ $msg->subject ?? '' }}</strong> — {{ Str::limit($msg->body, 60) }}
                </p>
            </div>
            @if($isUnread)
            <div class="size-2 rounded-full bg-primary flex-shrink-0"></div>
            @endif
        </a>
        @empty
        <div class="text-center py-12 text-slate-400">
            <span class="material-symbols-outlined" style="font-size:48px">inbox</span>
            <p class="mt-2">Your inbox is empty.</p>
        </div>
        @endforelse
    </div>
</div>
@endsection
