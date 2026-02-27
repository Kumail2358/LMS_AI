@extends('layouts.app')
@section('title', $message->subject)

@section('content')
@php
    $root       = $thread->first();
    $replyTo    = $message->sender_id === auth()->id() ? $message->receiver : $message->sender;
    $rootId     = $root->parent_message_id ?? $root->id;
@endphp

<div class="max-w-2xl mx-auto space-y-5">

    {{-- Header --}}
    <div class="flex items-center gap-3">
        <a href="{{ route('communications.inbox') }}"
           class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div class="min-w-0">
            <h2 class="text-xl font-black text-slate-900 truncate">{{ $root->subject }}</h2>
            <p class="text-xs text-slate-400">{{ $thread->count() }} {{ Str::plural('message', $thread->count()) }} in thread</p>
        </div>
    </div>

    {{-- Thread messages --}}
    <div class="space-y-3">
        @foreach ($thread as $msg)
            @php $isMine = $msg->sender_id === auth()->id(); @endphp
            <div class="flex gap-3 {{ $isMine ? 'flex-row-reverse' : '' }}">

                {{-- Avatar --}}
                <div class="size-9 rounded-full bg-primary flex items-center justify-center text-white text-sm font-bold flex-shrink-0 self-end">
                    {{ strtoupper(substr($msg->sender->name ?? '?', 0, 1)) }}
                </div>

                {{-- Bubble --}}
                <div class="max-w-[75%] space-y-1 {{ $isMine ? 'items-end' : 'items-start' }} flex flex-col">
                    <div class="flex items-center gap-2 px-1 {{ $isMine ? 'flex-row-reverse' : '' }}">
                        <span class="text-xs font-semibold text-slate-700">{{ $msg->sender->name }}</span>
                        <span class="text-xs text-slate-400">{{ $msg->created_at->format('M d, g:i A') }}</span>
                    </div>
                    <div class="px-4 py-3 rounded-2xl text-sm leading-relaxed break-words
                                {{ $isMine
                                    ? 'bg-primary text-white rounded-br-sm'
                                    : 'bg-white border border-slate-200 text-slate-700 shadow-sm rounded-bl-sm' }}">
                        {!! nl2br(e($msg->body)) !!}
                    </div>
                    @if (!$isMine && !$msg->is_read)
                        <span class="text-[10px] text-slate-400 px-1">Unread</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    {{-- Reply form --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 space-y-3">
        <p class="text-xs font-bold text-slate-500 uppercase tracking-wider">
            Reply to {{ $replyTo->name }}
        </p>
        <form method="POST" action="{{ route('communications.message.send') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="receiver_id"       value="{{ $replyTo->id }}">
            <input type="hidden" name="parent_message_id" value="{{ $rootId }}">
            <input type="hidden" name="subject"           value="{{ Str::startsWith($root->subject, 'Re:') ? $root->subject : 'Re: ' . $root->subject }}">
            <textarea name="body" rows="3"
                      class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                      placeholder="Write your reply..." required></textarea>
            <div class="flex justify-end">
                <button type="submit"
                        class="px-5 py-2.5 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/20 hover:opacity-90 transition-opacity flex items-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:16px">send</span>
                    Send Reply
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
