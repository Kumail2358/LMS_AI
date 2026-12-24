@extends('layouts.app')
@section('title', $exam->name)

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4 flex-wrap">
        <a href="{{ route('admin.exams') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to exams">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div class="flex-1">
            <h2 class="text-xl font-black text-slate-900">{{ $exam->name }}</h2>
            <p class="text-sm text-slate-500">{{ $exam->academicYear->name }}</p>
        </div>
        @foreach(['date_sheet' => 'Date Sheet', 'results' => 'Results'] as $what => $label)
        @php $shown = (bool) $exam->{"{$what}_published_at"}; @endphp
        <form method="POST" action="{{ route('admin.exams.publish', $exam) }}">
            @csrf
            <input type="hidden" name="what" value="{{ $what }}">
            <input type="hidden" name="show" value="{{ $shown ? 0 : 1 }}">
            <button type="submit" class="px-5 py-2.5 rounded-xl text-sm font-bold {{ $shown ? 'bg-white border border-slate-200 text-slate-700' : 'bg-primary text-white hover:opacity-90' }}">{{ $shown ? 'Hide' : 'Publish' }} {{ $label }}</button>
        </form>
        @endforeach
    </div>

    <div class="flex gap-2 flex-wrap">
        @foreach($grades as $option)
        <a href="{{ route('admin.exams.show', ['exam' => $exam, 'grade' => $option->id]) }}"
           class="px-4 py-2 rounded-xl text-sm font-bold {{ $option->is($grade) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $option->name }}</a>
        @endforeach
    </div>

    @if($errors->any())<p class="text-red-500 text-sm">{{ $errors->first() }}</p>@endif

    @if($subjects->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No courses are set up for this class in {{ $exam->academicYear->name }}.</p>
    @else
    <form method="POST" action="{{ route('admin.exams.papers', $exam) }}" class="space-y-4">
        @csrf @method('PUT')
        <input type="hidden" name="grade_level_id" value="{{ $grade->id }}">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                    <tr><th class="px-5 py-3.5">Subject</th><th class="px-2 py-3.5">Total Marks</th><th class="px-2 py-3.5">Pass Marks</th><th class="px-2 py-3.5">Date</th><th class="px-2 py-3.5">Starts</th><th class="px-2 py-3.5">Ends</th><th class="px-2 py-3.5">Room</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($subjects as $subject)
                    @php $paper = $papers[$subject->id] ?? null; @endphp
                    <tr>
                        <td class="px-5 py-3 font-bold text-slate-900">{{ $subject->name }}</td>
                        @foreach([['total_marks', 'number', 'w-24', $paper?->total_marks], ['pass_marks', 'number', 'w-24', $paper?->pass_marks], ['date', 'date', 'w-40', $paper?->date?->toDateString()], ['starts_at', 'time', 'w-32', $paper?->starts_at], ['ends_at', 'time', 'w-32', $paper?->ends_at], ['room', 'text', 'w-28', $paper?->room]] as [$field, $type, $width, $value])
                        <td class="px-2 py-3"><input type="{{ $type }}" name="papers[{{ $subject->id }}][{{ $field }}]" aria-label="{{ $subject->name }} {{ str_replace('_', ' ', $field) }}" value="{{ old("papers.{$subject->id}.{$field}", $value) }}" @if($type === 'number') min="0" step="0.01" @endif class="{{ $width }} bg-slate-50 border border-slate-200 rounded-lg px-2 py-2 text-sm focus:ring-2 focus:ring-primary outline-none"></td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <p class="text-xs text-slate-500">Leave total marks empty for a subject without a paper.</p>
            <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Papers</button>
        </div>
    </form>
    @endif

    @if($sections->isNotEmpty())
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-3">Marks and Report Cards</h3>
        @foreach($sections as $section)
        <div class="flex items-center gap-x-4 gap-y-1 flex-wrap py-2.5 border-t border-slate-50 text-sm">
            <span class="font-bold text-slate-900 w-40">{{ $section->gradeLevel->name }} {{ $section->name }}<span class="block text-xs font-normal text-slate-500">{{ $section->campus?->name }}</span></span>
            <span class="flex-1 flex flex-wrap gap-x-4 gap-y-1">
                @if($section->grade_level_id === $grade->id)
                @foreach($papers as $paper)<a href="{{ route('exams.marks', [$exam, $paper, $section]) }}" class="text-xs text-primary font-bold hover:underline">{{ $subjects->find($paper->subject_id)?->name }} marks</a>@endforeach
                @endif
            </span>
            <a href="{{ route('exams.cards', [$exam, $section]) }}" target="_blank" class="text-xs text-primary font-bold hover:underline">Report Cards</a>
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
