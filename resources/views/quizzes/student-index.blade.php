@extends('layouts.app')
@section('title', 'Quizzes')

@section('content')
@php $isParent = auth()->user()->isParent(); @endphp
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">{{ $isParent && $student ? "{$student->user->name}: Quizzes" : 'Quizzes' }}</h2>
    @if($errors->any())<p class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">{{ $errors->first() }}</p>@endif

    <x-child-tabs :children="$children" :student="$student" route="quizzes" />

    @forelse($quizzes as $quiz)
    @php $attempt = $quiz->attempts->first(); @endphp
    <article class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-center gap-4 flex-wrap">
        <div class="flex-1 min-w-48">
            <h3 class="font-bold text-slate-900">{{ $quiz->title }}</h3>
            <p class="text-xs text-slate-500">{{ $quiz->course->subject->name }}, {{ $quiz->questions->count() }} question(s){{ $quiz->minutes ? ", {$quiz->minutes} " . Str::plural("minute", $quiz->minutes) : '' }}</p>
            <p class="text-xs text-slate-500">{{ $quiz->opens_at->format('D d M, g:i A') }} to {{ $quiz->closes_at->format('D d M, g:i A') }}</p>
        </div>
        @if($attempt?->submitted_at)
        <p class="text-sm"><strong class="text-lg text-slate-900">{{ $attempt->score }}</strong> out of {{ $quiz->total() }}</p>
        <a href="{{ route('quiz-attempts.show', $attempt) }}" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Result</a>
        @elseif($attempt || $quiz->isOpen())
            @if($isParent)<span class="text-sm font-bold text-amber-700">{{ $attempt ? 'Working now' : 'Not taken yet' }}</span>
            @else<a href="{{ route('quizzes.take', $quiz) }}" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">{{ $attempt ? 'Continue' : 'Open' }}</a>@endif
        @else
        <span class="text-sm font-bold {{ $quiz->hasClosed() ? 'text-red-600' : 'text-slate-500' }}">{{ $quiz->hasClosed() ? 'Missed' : 'Not open yet' }}</span>
        @endif
    </article>
    @empty
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No quizzes this term.</p>
    @endforelse
</div>
@endsection
