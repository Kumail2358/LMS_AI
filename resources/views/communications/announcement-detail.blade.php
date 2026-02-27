@extends('layouts.app')
@section('title', $announcement->title)

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('communications.announcements') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        @if(auth()->user()->isAdmin() || auth()->user()->isTeacher())
        <div class="ml-auto flex gap-2">
            <a href="{{ route('announcements.edit', $announcement) }}"
               class="flex items-center gap-1.5 px-4 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5 transition-colors">
                <span class="material-symbols-outlined" style="font-size:15px">edit</span> Edit
            </a>
            <form method="POST" action="{{ route('announcements.delete', $announcement) }}" onsubmit="return confirm('Delete this announcement?')">
                @csrf @method('DELETE')
                <button type="submit" class="flex items-center gap-1.5 px-4 py-2.5 border border-red-200 text-red-600 rounded-xl text-sm font-bold hover:bg-red-50 transition-colors">
                    <span class="material-symbols-outlined" style="font-size:15px">delete</span> Delete
                </button>
            </form>
        </div>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        {{-- Header --}}
        <div class="bg-primary px-6 py-6 text-white">
            @php
            $pBadge = ['urgent'=>'bg-red-500','high'=>'bg-orange-500','normal'=>'bg-blue-500','low'=>'bg-slate-500'];
            @endphp
            <div class="flex items-center gap-2 mb-3">
                <span class="px-2 py-0.5 text-[10px] font-black uppercase rounded bg-white/20">{{ $announcement->priority }}</span>
                <span class="px-2 py-0.5 text-[10px] font-black uppercase rounded bg-white/20">{{ $announcement->audience }}</span>
                @if($announcement->category)
                <span class="px-2 py-0.5 text-[10px] font-black uppercase rounded bg-white/20">{{ $announcement->category }}</span>
                @endif
            </div>
            <h1 class="text-2xl font-black">{{ $announcement->title }}</h1>
            <div class="flex items-center gap-3 mt-3 text-white/70 text-sm">
                <span class="material-symbols-outlined" style="font-size:16px">person</span>
                <span>{{ $announcement->author->name ?? 'System' }}</span>
                <span>•</span>
                <span class="material-symbols-outlined" style="font-size:16px">schedule</span>
                <span>{{ $announcement->published_at?->format('M d, Y g:i A') }}</span>
            </div>
        </div>

        {{-- Content --}}
        <div class="p-6">
            <div class="prose prose-sm max-w-none text-slate-700">
                {!! nl2br(e($announcement->body)) !!}
            </div>

            @if($announcement->attachment_path)
            <div class="mt-6 p-4 bg-slate-50 rounded-xl border border-slate-200 flex items-center gap-3">
                <span class="material-symbols-outlined text-primary">attach_file</span>
                <div>
                    <p class="text-sm font-bold text-slate-900">Attachment</p>
                    <a href="{{ asset('storage/' . $announcement->attachment_path) }}" target="_blank"
                       class="text-xs text-primary hover:underline">Download file</a>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
