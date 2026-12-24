@extends('layouts.app')
@section('title', 'Class Diary')

@section('content')
@php
$next  = $from->copy()->addWeek();
$query = fn ($date) => array_filter(['student' => $children->count() > 1 ? $student?->id : null, 'date' => $date->toDateString()]);
@endphp
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ auth()->user()->isParent() && $student ? "{$student->user->name}: Class Diary" : 'Class Diary' }}</h2>
            <p class="text-sm text-slate-500">Week of {{ $from->format('d M Y') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('diary', $query($from->copy()->subWeek())) }}" class="px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Previous Week</a>
            @if($next->lte(today()))<a href="{{ route('diary', $query($next)) }}" class="px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Next Week</a>@endif
        </div>
    </div>

    <x-child-tabs :children="$children" :student="$student" route="diary" :query="['date' => $from->toDateString()]" />

    @forelse($days as $entries)
    <section class="bg-white rounded-xl border border-slate-200 shadow-sm">
        <h3 class="font-bold text-slate-900 px-5 py-3 border-b border-slate-200">{{ $entries->first()->date->format('l, d M') }}</h3>
        <div class="divide-y divide-slate-100">
            @foreach($entries as $entry)
            <article class="px-5 py-4">
                <h4 class="font-bold text-slate-900">{{ $entry->course->subject->name }} <span class="text-xs font-normal text-slate-500">{{ $entry->writer?->name }}</span></h4>
                @include('diary._entry')
            </article>
            @endforeach
        </div>
    </section>
    @empty
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">Nothing in the diary for this week.</p>
    @endforelse
</div>
@endsection
