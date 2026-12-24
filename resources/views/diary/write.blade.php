@extends('layouts.app')
@section('title', 'Class Diary')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">Class Diary</h2>
            <p class="text-sm text-slate-500">{{ $date->format('l, d M Y') }}. Students and their parents can read what you write here.</p>
        </div>
        @include('diary._date')
    </div>

    @if($errors->any())
    <ul class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700 space-y-1">
        <li class="font-bold">Nothing was saved.</li>
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
    @endif

    @if($courses->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No courses assigned for this semester.</p>
    @else
    <form method="POST" action="{{ route('diary.save') }}">
        @csrf
        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <div class="space-y-4">
            @foreach($courses as $course)
            @php $entry = $entries[$course->id] ?? null; @endphp
            <fieldset class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <legend class="sr-only">{{ $course->subject->name }}, {{ $course->classSection->name }}</legend>
                <div class="flex items-center gap-2 flex-wrap mb-3">
                    <h3 class="font-bold text-slate-900">{{ $course->subject->name }}</h3>
                    <span class="text-xs text-slate-500">{{ $course->classSection->gradeLevel?->name }} {{ $course->classSection->name }}</span>
                    @if($course->lessons->contains('day', $date->dayOfWeekIso))<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-primary/10 text-primary">On the timetable this day</span>@endif
                    <span class="ml-auto text-xs font-bold {{ $entry ? 'text-emerald-700' : 'text-slate-400' }}">{{ $entry ? 'Written' : 'Not written' }}</span>
                </div>
                @if($plans->get($course->id)?->topics->isNotEmpty())<p class="text-xs text-slate-500 mb-3">Planned this week: {{ $plans[$course->id]->topics->pluck('title')->implode(', ') }}</p>@endif
                <div class="grid md:grid-cols-2 gap-4">
                    @foreach(['classwork' => 'Done in class', 'homework' => 'To do at home'] as $field => $label)
                    <div>
                        <label for="{{ $field }}-{{ $course->id }}" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">{{ $label }}</label>
                        <textarea id="{{ $field }}-{{ $course->id }}" name="entries[{{ $course->id }}][{{ $field }}]" rows="3" maxlength="2000" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old("entries.{$course->id}.{$field}", $entry?->$field) }}</textarea>
                    </div>
                    @endforeach
                </div>
            </fieldset>
            @endforeach
            <div class="flex items-center justify-between gap-4 flex-wrap">
                <p class="text-xs text-slate-500">Leave a subject empty if there is nothing to write. Clearing both boxes removes the entry.</p>
                <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Diary</button>
            </div>
        </div>
    </form>
    @endif
</div>
@endsection
