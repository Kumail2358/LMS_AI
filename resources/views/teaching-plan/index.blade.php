@extends('layouts.app')
@section('title', 'Teaching Plan')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">Teaching Plan</h2>
        <p class="text-sm text-slate-500">Start with the syllabus, then plan each week from it and tick what has been taught.</p>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($courses as $course)
        @php $done = $progress[$course->id]; $percent = $done['total'] ? (int) round($done['covered'] / $done['total'] * 100) : 0; @endphp
        <article class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900">{{ $course->subject->name }}</h3>
            <p class="text-xs text-slate-500">{{ $course->classSection->gradeLevel?->name }} {{ $course->classSection->name }}, {{ $course->teacher->name }}</p>

            @if($done['total'])
            <div class="mt-4 h-2 bg-slate-100 rounded-full overflow-hidden"><div class="h-full bg-primary" style="width:{{ $percent }}%"></div></div>
            <p class="text-xs text-slate-600 mt-2">{{ $done['covered'] }} of {{ $done['total'] }} topics covered ({{ $percent }}%)</p>
            <p class="text-xs font-bold mt-1 {{ $done['late'] ? 'text-red-600' : 'text-slate-500' }}">{{ $done['late'] ? "{$done['late']} planned topic(s) not covered in time" : ($done['planned'] ? 'This week is planned' : 'Nothing planned this week') }}</p>
            @else
            <p class="text-sm text-slate-400 mt-4">No syllabus yet.</p>
            @endif

            <div class="flex gap-2 mt-4">
                <a href="{{ route('teaching-plan.show', $course) }}" class="flex-1 py-2.5 bg-primary text-white text-xs font-bold rounded-lg text-center hover:opacity-90">Weekly Plan</a>
                @if($course->classSection->gradeLevel)
                <a href="{{ route('teaching-plan.syllabus', [$course->subject, $course->classSection->gradeLevel]) }}" class="flex-1 py-2.5 border border-primary text-primary text-xs font-bold rounded-lg text-center hover:bg-primary/5">Syllabus</a>
                @endif
            </div>
        </article>
        @empty
        <p class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No courses this term.</p>
        @endforelse
    </div>
</div>
@endsection
