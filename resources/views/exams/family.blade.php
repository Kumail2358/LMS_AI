@extends('layouts.app')
@section('title', 'Exams')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Exams{{ $student && auth()->user()->isParent() ? ": {$student->user->name}" : '' }}</h2>
    @if($children->count() > 1)
    <div class="flex gap-2 flex-wrap">
        @foreach($children as $child)
        <a href="{{ route('exams', ['student' => $child->id]) }}" class="px-4 py-2 rounded-xl text-sm font-bold {{ $child->is($student) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $child->user->name }}</a>
        @endforeach
    </div>
    @endif
    @forelse($exams as ['exam' => $exam, 'section' => $section])
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center gap-4 mb-3">
            <div class="flex-1"><h3 class="font-bold text-slate-900">{{ $exam->name }}</h3><p class="text-xs text-slate-500">{{ $exam->academicYear->name }}</p></div>
            @if($exam->results_published_at)
            <a href="{{ route('exams.card', [$exam, $student]) }}" target="_blank" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Report Card</a>
            @endif
        </div>
        @if($exam->date_sheet_published_at)
        <div class="overflow-x-auto"><x-date-sheet :papers="$exam->papers->where('grade_level_id', $section->grade_level_id)" /></div>
        @endif
    </div>
    @empty
    <p class="bg-white rounded-xl border border-slate-200 p-10 text-center text-sm text-slate-400">No date sheets or results yet.</p>
    @endforelse
</div>
@endsection
