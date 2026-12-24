@extends('layouts.app')
@section('title', 'Class Diary')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">Class Diary</h2>
            <p class="text-sm text-slate-500">{{ $date->format('l, d M Y') }}. Teachers write it, and students and parents read it.</p>
        </div>
        @include('diary._date')
    </div>

    <div class="flex gap-2 flex-wrap">
        @foreach($sections as $option)
        <a href="{{ route('diary', ['section' => $option->id, 'date' => $date->toDateString()]) }}"
           class="px-4 py-2 rounded-xl text-sm font-bold {{ $option->is($section) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $option->gradeLevel?->name }} {{ $option->name }} <span class="font-normal">({{ $option->courses->whereIn('id', $entries->keys())->count() }} of {{ $option->courses->count() }})</span></a>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
        @forelse($section?->courses->sortBy('subject.name') ?? [] as $course)
        <article class="px-5 py-4">
            <h3 class="font-bold text-slate-900">{{ $course->subject->name }} <span class="text-xs font-normal text-slate-500">{{ $entries->get($course->id)?->writer?->name ?? $course->teacher->name }}</span></h3>
            @if($entry = $entries->get($course->id)) @include('diary._entry') @else <p class="text-sm text-slate-400">Not written</p> @endif
        </article>
        @empty
        <p class="p-8 text-center text-slate-500">{{ $section ? 'This class has no courses this term.' : 'Add a class section first.' }}</p>
        @endforelse
    </div>
</div>
@endsection
