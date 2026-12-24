@extends('layouts.app')
@section('title', 'Quiz')

@section('content')
@php
$total = $quiz->total();
$done  = $attempts->whereNotNull('submitted_at');
@endphp
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div class="flex items-center gap-4">
            <a href="{{ route('quizzes') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to quizzes">
                <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
            </a>
            <div>
                <h2 class="text-xl font-black text-slate-900">{{ $quiz->title }}</h2>
                <p class="text-sm text-slate-500">{{ $quiz->course->subject->name }}, {{ $quiz->course->classSection->gradeLevel?->name }} {{ $quiz->course->classSection->name }}. {{ $quiz->opens_at->format('d M Y, g:i A') }} to {{ $quiz->closes_at->format('d M Y, g:i A') }}{{ $quiz->minutes ? ", {$quiz->minutes} " . Str::plural("minute", $quiz->minutes) : '' }}</p>
            </div>
        </div>
        @if($owns)
        <div class="flex gap-2">
            <a href="{{ route('quizzes.edit', $quiz) }}" class="px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Edit</a>
            @if($canChange)
            <form method="POST" action="{{ route('quizzes.destroy', $quiz) }}" onsubmit="return confirm('Delete this quiz?')">
                @csrf @method('DELETE')
                <button type="submit" class="px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold text-red-600 hover:border-red-400">Delete</button>
            </form>
            @endif
            @if(!$quiz->published_at)
            <form method="POST" action="{{ route('quizzes.publish', $quiz) }}">
                @csrf
                <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Publish</button>
            </form>
            @endif
        </div>
        @endif
    </div>

    @if($errors->any())<p class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">{{ $errors->first() }}</p>@endif
    @if(!$quiz->published_at)<p class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">This is a draft. Students see it after {{ $owns ? 'you publish it' : 'the teacher publishes it' }}.</p>@endif

    @if($quiz->published_at)
    <section class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <div class="px-5 py-4 flex items-center justify-between gap-4 flex-wrap">
            <h3 class="font-bold text-slate-900">Results</h3>
            <p class="text-sm text-slate-500">{{ $done->count() }} of {{ $students->count() }} handed in{{ $done->isNotEmpty() && $total ? ', average ' . round($done->avg('score') / $total * 100) . '%' : '' }}</p>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-slate-100 border-t border-slate-200">
                @foreach($students as $student)
                @php $attempt = $attempts->get($student->id); @endphp
                <tr>
                    <td class="px-5 py-3 font-bold text-slate-900">{{ $student->user->name }}</td>
                    <td class="px-5 py-3 text-slate-600">
                        @if($attempt?->submitted_at) {{ $attempt->score }} out of {{ $total }}
                        @elseif($attempt) Working now
                        @else <span class="text-slate-400">{{ $quiz->hasClosed() ? 'Missed' : 'Not started' }}</span>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-right">@if($attempt?->submitted_at)<a href="{{ route('quiz-attempts.show', $attempt) }}" class="text-xs text-primary font-bold hover:underline">Open</a>@endif</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </section>
    @endif

    <section class="bg-white rounded-xl border border-slate-200 shadow-sm">
        <h3 class="px-5 py-4 font-bold text-slate-900">Questions ({{ $quiz->questions->count() }}), {{ $total }} mark(s)</h3>
        @php $hasForm = $canChange && $quiz->questions->isNotEmpty(); @endphp
        @if($hasForm)<form method="POST" action="{{ route('quizzes.questions.update', $quiz) }}">@csrf @method('PUT') @endif
            <div class="divide-y divide-slate-100 border-t border-slate-200">
                @forelse($quiz->questions as $question)
                <article class="px-5 py-4 flex items-start gap-3 flex-wrap">
                    @if($canChange)
                    <input type="number" name="questions[{{ $question->id }}][position]" value="{{ $question->position }}" min="0" max="9999" required aria-label="Order" class="w-16 bg-slate-50 border border-slate-200 rounded-lg px-2 py-2 text-sm">
                    @else
                    <span class="font-bold text-slate-500">{{ $question->position }}</span>
                    @endif
                    <div class="flex-1 min-w-48">
                        <p dir="auto" class="font-bold text-slate-900 whitespace-pre-line break-words">{{ $question->text }}</p>
                        <p dir="auto" class="text-sm text-emerald-700 mt-1 break-words">{{ implode(', ', $question->rightAnswers()) }}</p>
                        @if($done->isNotEmpty())<p class="text-xs text-slate-500 mt-1">{{ $done->filter(fn ($attempt) => ($attempt->marks[$question->id] ?? 0) >= $question->marks)->count() }} of {{ $done->count() }} got full marks</p>@endif
                    </div>
                    @if($canChange)
                    <label class="flex items-center gap-2 text-xs text-slate-600">Marks <input type="number" name="questions[{{ $question->id }}][marks]" value="{{ $question->marks }}" min="0.5" max="100" step="0.5" required class="w-20 bg-slate-50 border border-slate-200 rounded-lg px-2 py-2 text-sm"></label>
                    <label class="flex items-center gap-1.5 text-xs text-slate-600 py-2"><input type="checkbox" name="questions[{{ $question->id }}][remove]" value="1" class="rounded border-slate-300 text-red-600 focus:ring-red-500"> Remove</label>
                    @else
                    <span class="text-xs text-slate-500">{{ $question->marks }} mark(s)</span>
                    @endif
                </article>
                @empty
                <p class="px-5 py-8 text-center text-sm text-slate-500">No questions yet.</p>
                @endforelse
            </div>
            @if($hasForm)
            <div class="px-5 py-4 border-t border-slate-200 text-right"><button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Save Questions</button></div>
        </form>
            @endif
    </section>

    @if($canChange && $quiz->course->classSection->gradeLevel)
    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <h3 class="font-bold text-slate-900">Add from the Question Bank</h3>
            <a href="{{ route('question-bank.create', [$quiz->course->subject, $quiz->course->classSection->gradeLevel]) }}" class="text-xs text-primary font-bold hover:underline">Write a new question</a>
        </div>
        @include('question-bank._filter', ['action' => route('quizzes.show', $quiz)])
        <form method="POST" action="{{ route('quizzes.questions.add', $quiz) }}">
            @csrf
            <div class="divide-y divide-slate-100 border-y border-slate-100 max-h-96 overflow-y-auto">
                @forelse($bank as $question)
                <label class="flex items-start gap-3 py-3 cursor-pointer">
                    <input type="checkbox" name="questions[]" value="{{ $question->id }}" class="mt-0.5 size-5 rounded border-slate-300 text-primary focus:ring-primary">
                    <span class="flex-1 min-w-0"><span dir="auto" class="block text-sm text-slate-900 break-words">{{ $question->text }}</span><span class="text-xs text-slate-500">{{ \App\Models\Question::DIFFICULTIES[$question->difficulty] }}, {{ $question->marks }} mark(s){{ $question->topic ? ", {$question->topic->title}" : '' }}</span></span>
                </label>
                @empty
                <p class="py-6 text-center text-sm text-slate-500">No other questions in the bank.</p>
                @endforelse
            </div>
            @if($bank->isNotEmpty())<button type="submit" class="mt-4 px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Add Ticked Questions</button>@endif
        </form>
    </section>
    @endif
</div>
@endsection
