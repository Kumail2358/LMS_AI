@extends('layouts.app')
@section('title', 'Quiz')

@section('content')
<div class="max-w-xl mx-auto bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
    <div>
        <h2 class="text-xl font-black text-slate-900">{{ $quiz->title }}</h2>
        <p class="text-sm text-slate-500">{{ $quiz->course->subject->name }}</p>
    </div>
    @if($errors->any())<p class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
    @if($quiz->instructions)<p dir="auto" class="text-sm text-slate-700 whitespace-pre-line break-words">{{ $quiz->instructions }}</p>@endif
    <ul class="text-sm text-slate-600 list-disc pl-5 space-y-1">
        <li>{{ $quiz->questions->count() }} question(s), {{ $quiz->total() }} mark(s).</li>
        <li>{{ $quiz->minutes ? "You have {$quiz->minutes} " . Str::plural("minute", $quiz->minutes) . " from when you press Start, and the clock does not stop." : 'You have until the quiz closes.' }}</li>
        <li>It closes on {{ $quiz->closes_at->format('D d M, g:i A') }}.</li>
        <li>You can take it once. Your answers are saved as you go.</li>
    </ul>
    @if($quiz->isOpen())
    <form method="POST" action="{{ route('quizzes.start', $quiz) }}">
        @csrf
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Start</button>
    </form>
    @else
    <p class="text-sm font-bold text-slate-900">{{ $quiz->hasClosed() ? 'This quiz is closed.' : 'This quiz opens on ' . $quiz->opens_at->format('D d M, g:i A') . '.' }}</p>
    @endif
</div>
@endsection
