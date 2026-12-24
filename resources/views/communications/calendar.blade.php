@extends('layouts.app')
@section('title', 'Calendar & Events')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h2 class="text-xl font-black text-slate-900">Calendar & Events</h2>
        @if(auth()->user()->isAdmin() || auth()->user()->isTeacher())
        <button onclick="document.getElementById('eventModal').classList.remove('hidden')"
                class="flex items-center gap-2 px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined" style="font-size:16px">add</span> Add Event
        </button>
        @endif
    </div>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Upcoming events --}}
        <div class="space-y-3">
            <h3 class="font-bold text-slate-700 text-sm uppercase tracking-wider">Upcoming Events</h3>
            @forelse($upcomingEvents as $event)
            @php
            $catColors = ['academic'=>'bg-blue-50 border-blue-200 text-blue-600','holiday'=>'bg-emerald-50 border-emerald-200 text-emerald-600','exam'=>'bg-red-50 border-red-200 text-red-600','activity'=>'bg-violet-50 border-violet-200 text-violet-600','meeting'=>'bg-amber-50 border-amber-200 text-amber-600'];
            $cc = $catColors[$event->category ?? 'academic'] ?? $catColors['academic'];
            @endphp
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex items-start gap-4">
                <div class="bg-primary text-white rounded-xl px-3 py-2 text-center flex-shrink-0 min-w-14">
                    <span class="text-xs font-bold block">{{ $event->starts_at->format('M') }}</span>
                    <span class="text-2xl font-black leading-none">{{ $event->starts_at->format('d') }}</span>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-[10px] font-black px-2 py-0.5 rounded border {{ $cc }} uppercase">{{ $event->category ?? 'event' }}</span>
                    </div>
                    <h4 class="font-bold text-slate-900 truncate">{{ $event->title }}</h4>
                    @if($event->description)
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2">{{ $event->description }}</p>
                    @endif
                    <p class="text-xs text-slate-400 mt-1">
                        {{ $event->starts_at->format('g:i A') }}
                        @if($event->ends_at && $event->ends_at != $event->starts_at)
                        — {{ $event->ends_at->format('M d, g:i A') }}
                        @endif
                        @if($event->location)
                        • {{ $event->location }}
                        @endif
                    </p>
                </div>
            </div>
            @empty
            <div class="bg-white rounded-xl border border-slate-200 p-8 text-center">
                <span class="material-symbols-outlined text-slate-300" style="font-size:36px">event</span>
                <p class="text-slate-400 mt-2 text-sm">No upcoming events.</p>
            </div>
            @endforelse
        </div>

        {{-- Past events --}}
        <div class="space-y-3">
            <h3 class="font-bold text-slate-700 text-sm uppercase tracking-wider">Past Events</h3>
            @forelse($pastEvents as $event)
            <div class="bg-slate-50 rounded-xl border border-slate-100 p-4 flex items-start gap-4 opacity-75">
                <div class="bg-slate-400 text-white rounded-xl px-3 py-2 text-center flex-shrink-0 min-w-14">
                    <span class="text-xs font-bold block">{{ $event->starts_at->format('M') }}</span>
                    <span class="text-2xl font-black leading-none">{{ $event->starts_at->format('d') }}</span>
                </div>
                <div class="flex-1 min-w-0">
                    <h4 class="font-bold text-slate-700 truncate">{{ $event->title }}</h4>
                    <p class="text-xs text-slate-400 mt-0.5">{{ $event->starts_at->format('M d, Y') }}</p>
                </div>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-4">No past events.</p>
            @endforelse
        </div>
    </div>
</div>

{{-- Add Event Modal --}}
@if(auth()->user()->isAdmin() || auth()->user()->isTeacher())
<div id="eventModal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-2xl">
        <div class="flex justify-between mb-4">
            <h3 class="font-black text-slate-900">Add Event</h3>
            <button onclick="document.getElementById('eventModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="{{ route('events.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Event Title *</label>
                <input type="text" name="title" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none" required>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Description</label>
                <textarea name="description" rows="2" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"></textarea>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Start *</label>
                    <input type="datetime-local" name="starts_at" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none" required>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">End *</label>
                    <input type="datetime-local" name="ends_at" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Category</label>
                    <select name="category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        @foreach(['academic','holiday','exam','activity','meeting','other'] as $c)
                        <option value="{{ $c }}">{{ ucfirst($c) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Location</label>
                    <input type="text" name="location" placeholder="Room, building..." class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Audience</label>
                    <select name="audience" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        @foreach(['all','students','teachers','parents'] as $c)
                        <option value="{{ $c }}">{{ ucfirst($c) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30">Save Event</button>
        </form>
    </div>
</div>
@endif
@endsection
