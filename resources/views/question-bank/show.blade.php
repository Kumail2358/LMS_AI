@extends('layouts.app')
@section('title', 'Question Bank')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div class="flex items-center gap-4">
            <a href="{{ route('question-bank') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to all banks">
                <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
            </a>
            <h2 class="text-xl font-black text-slate-900">{{ $subject->name }}, {{ $gradeLevel->name }}: Questions</h2>
        </div>
        <div class="flex gap-2 flex-wrap">
            @can('feature', 'ai-questions')
            <a href="{{ route('question-bank.drafts', [$subject, $gradeLevel]) }}" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">{{ $drafts ? "AI Drafts ({$drafts})" : 'Write with AI' }}</a>
            @endcan
            <a href="{{ route('question-bank.create', [$subject, $gradeLevel]) }}" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Add Question</a>
        </div>
    </div>

    @include('question-bank._filter', ['action' => route('question-bank.show', [$subject, $gradeLevel])])

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
        @forelse($questions as $question)
        <article class="px-5 py-4 flex items-start gap-4">
            <div class="flex-1 min-w-0">
                <p dir="auto" class="font-bold text-slate-900 whitespace-pre-line break-words">{{ $question->text }}</p>
                <p dir="auto" class="text-sm text-emerald-700 mt-1 break-words">{{ implode(', ', $question->rightAnswers()) }}</p>
                <p class="text-xs text-slate-500 mt-1">{{ \App\Models\Question::TYPES[$question->type] }}, {{ strtolower(\App\Models\Question::DIFFICULTIES[$question->difficulty]) }}, {{ $question->marks }} mark(s){{ $question->topic ? ", {$question->topic->title}" : '' }}</p>
            </div>
            <a href="{{ route('question-bank.edit', [$subject, $gradeLevel, $question]) }}" class="text-xs text-primary font-bold hover:underline">Edit</a>
            <form method="POST" action="{{ route('question-bank.destroy', [$subject, $gradeLevel, $question]) }}" onsubmit="return confirm('Delete this question from the bank?')">
                @csrf @method('DELETE')
                <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete</button>
            </form>
        </article>
        @empty
        <p class="p-8 text-center text-slate-500">No questions found.</p>
        @endforelse
    </div>
    {{ $questions->links() }}
</div>
@endsection
