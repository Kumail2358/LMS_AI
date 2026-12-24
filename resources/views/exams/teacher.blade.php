@extends('layouts.app')
@section('title', 'Exams')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Exams</h2>
    @forelse($exams as $exam)
    @php
    $mine = $exam->papers->flatMap(fn ($paper) => $courses
        ->filter(fn ($course) => $course->subject_id === $paper->subject_id && $course->classSection->grade_level_id === $paper->grade_level_id && $course->classSection->academic_year_id === $exam->academic_year_id)
        ->unique('class_section_id')
        ->map(fn ($course) => [$paper, $course->classSection]));
    $own = $sections->filter(fn ($section) => $section->academic_year_id === $exam->academic_year_id && $exam->papers->contains('grade_level_id', $section->grade_level_id));
    @endphp
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h3 class="font-bold text-slate-900">{{ $exam->name }}</h3>
        <p class="text-xs text-slate-500 mb-3">{{ $exam->results_published_at ? 'Results are published, so marks can no longer be changed here.' : 'Enter marks for your subjects.' }}</p>
        @forelse($mine as [$paper, $section])
        <div class="flex items-center gap-4 py-2.5 border-t border-slate-50 text-sm">
            <span class="flex-1"><strong class="text-slate-900">{{ $paper->subject->name }}</strong>, {{ $section->gradeLevel?->name }} {{ $section->name }}<span class="block text-xs text-slate-500">{{ $paper->date?->format('D, d M Y') ?? 'No date yet' }}{{ $paper->starts_at ? ", {$paper->starts_at} to {$paper->ends_at}" : '' }}</span></span>
            <a href="{{ route('exams.marks', [$exam, $paper, $section]) }}" class="text-xs text-primary font-bold hover:underline">{{ $exam->results_published_at ? 'View Marks' : 'Enter Marks' }}</a>
        </div>
        @empty
        <p class="text-sm text-slate-400 py-2">None of your subjects has a paper in this exam.</p>
        @endforelse
        @foreach($own as $section)
        <div class="flex items-center gap-4 py-2.5 border-t border-slate-50 text-sm">
            <span class="flex-1">Your class: <strong class="text-slate-900">{{ $section->gradeLevel?->name }} {{ $section->name }}</strong></span>
            <a href="{{ route('exams.cards', [$exam, $section]) }}" target="_blank" class="text-xs text-primary font-bold hover:underline">Report Cards</a>
        </div>
        @endforeach
    </div>
    @empty
    <p class="bg-white rounded-xl border border-slate-200 p-10 text-center text-sm text-slate-400">No exams this year yet.</p>
    @endforelse
</div>
@endsection
