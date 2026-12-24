@extends('layouts.app')
@section('title', 'Quiz Result')

@section('content')
@php $total = $quiz->total(); @endphp
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex items-center gap-4 flex-wrap">
        <a href="{{ $isStaff ? route('quizzes.show', $quiz) : route('quizzes', auth()->user()->isParent() ? ['student' => $attempt->student_id] : []) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div class="flex-1 min-w-48">
            <h2 class="text-xl font-black text-slate-900">{{ $quiz->title }}</h2>
            <p class="text-sm text-slate-500">{{ $attempt->student->user->name }}, {{ $quiz->course->subject->name }}, handed in {{ $attempt->submitted_at->format('d M Y, g:i A') }}</p>
        </div>
        <p class="text-right"><strong class="text-2xl font-black text-slate-900">{{ $attempt->score }}</strong> <span class="text-sm text-slate-500">out of {{ $total }}{{ $total ? ' (' . round($attempt->score / $total * 100) . '%)' : '' }}</span></p>
    </div>

    @if($errors->any())<p class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">{{ $errors->first() }}</p>@endif

    @if(!$showAnswers)
    <p class="bg-white rounded-xl border border-slate-200 p-6 text-sm text-slate-600">The questions and right answers show here after the quiz closes on {{ $quiz->closes_at->format('D d M, g:i A') }}.</p>
    @else
    <form method="POST" action="{{ route('quiz-attempts.mark', $attempt) }}">
        @csrf @method('PUT')
        <div class="space-y-3">
            @foreach($quiz->questions as $question)
            @php $marks = $attempt->marks[$question->id] ?? 0; $given = $question->inWords($attempt->answers[$question->id] ?? null); @endphp
            <article class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-start gap-4 flex-wrap">
                <div class="flex-1 min-w-48 text-sm">
                    <p dir="auto" class="font-bold text-slate-900 whitespace-pre-line break-words">{{ $question->position }}. {{ $question->text }}</p>
                    <p class="mt-2 {{ $marks >= $question->marks ? 'text-emerald-700' : 'text-red-600' }}">{{ $isStaff ? 'Answer' : 'Given answer' }}: <span dir="auto" class="font-bold break-words">{{ $given ? implode(', ', $given) : 'none' }}</span></p>
                    @if($marks < $question->marks)<p class="text-slate-700">Right answer: <span dir="auto" class="font-bold break-words">{{ implode($question->type === 'typed' ? ' or ' : ', ', $question->rightAnswers()) }}</span></p>@endif
                    @if($question->explanation)<p dir="auto" class="mt-2 text-slate-500 whitespace-pre-line break-words">{{ $question->explanation }}</p>@endif
                </div>
                @if($canMark)
                <label class="flex items-center gap-2 text-xs text-slate-500"><input type="number" name="marks[{{ $question->id }}]" value="{{ old("marks.{$question->id}", $marks) }}" min="0" max="{{ $question->marks }}" step="0.5" required aria-label="Marks for question {{ $question->position }}" class="w-20 bg-slate-50 border border-slate-200 rounded-lg px-2 py-2 text-sm text-slate-900"> out of {{ $question->marks }}</label>
                @else
                <span class="text-sm font-bold text-slate-900">{{ $marks }} out of {{ $question->marks }}</span>
                @endif
            </article>
            @endforeach
            @if($canMark)<div class="text-right"><button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Marks</button></div>@endif
        </div>
    </form>
    @endif

    @if($canMark)
    <form method="POST" action="{{ route('quiz-attempts.destroy', $attempt) }}" onsubmit="return confirm('Delete these answers and marks, so the student can start again?')" class="text-right">
        @csrf @method('DELETE')
        <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Let the student take it again</button>
    </form>
    @endif
</div>
@endsection
