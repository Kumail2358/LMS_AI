@extends('layouts.app')
@section('title', 'Exam Marks')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ auth()->user()->can('exams.manage') ? route('admin.exams.show', ['exam' => $exam, 'grade' => $paper->grade_level_id]) : route('exams') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to exam">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $paper->subject->name }}, {{ $section->gradeLevel?->name }} {{ $section->name }}</h2>
            <p class="text-sm text-slate-500">{{ $exam->name }}: out of {{ $paper->total_marks }}, pass at {{ $paper->pass_marks }}{{ $locked ? '. Results are published, so ask the office for corrections.' : '' }}</p>
        </div>
    </div>

    @if($errors->any())<p class="text-red-500 text-sm">{{ $errors->first() }}</p>@endif

    <form method="POST" action="{{ route('exams.marks.save', [$exam, $paper, $section]) }}" class="space-y-4">
        @csrf
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
            @forelse($students as $student)
            @php $mark = $marks[$student->id] ?? null; $retry = session()->hasOldInput(); @endphp
            <div class="px-5 py-3 flex items-center gap-5">
                <div class="flex-1"><p class="text-sm font-bold text-slate-900">{{ $student->user->name }}</p><p class="text-xs text-slate-500">{{ $student->student_id }}</p></div>
                <label class="flex items-center gap-1.5 text-xs font-semibold text-slate-600">
                    <input type="checkbox" name="absent[{{ $student->id }}]" value="1" @checked($retry ? old("absent.{$student->id}") : ($mark && $mark->marks === null)) @disabled($locked) class="rounded border-slate-300 text-primary focus:ring-primary"> Absent
                </label>
                <input type="number" name="marks[{{ $student->id }}]" aria-label="Marks for {{ $student->user->name }}" min="0" max="{{ $paper->total_marks }}" step="0.01" value="{{ old("marks.{$student->id}", $mark?->marks) }}" @disabled($locked)
                       class="w-28 text-center bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>
            @empty
            <p class="text-center py-10 text-sm text-slate-400">No students take this subject.</p>
            @endforelse
        </div>
        @if($students->isNotEmpty() && !$locked)
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <p class="text-xs text-slate-500">An empty box means not marked yet. Tick Absent for a student who missed the paper.</p>
            <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Marks</button>
        </div>
        @endif
    </form>
</div>
@endsection
