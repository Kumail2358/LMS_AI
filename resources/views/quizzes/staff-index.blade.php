@extends('layouts.app')
@section('title', 'Quizzes')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">Quizzes</h2>
            <p class="text-sm text-slate-500">Students take them here, and they are marked at once.</p>
        </div>
        @if($canCreate)<a href="{{ route('quizzes.create') }}" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">New Quiz</a>@endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
        @forelse($quizzes as $quiz)
        <a href="{{ route('quizzes.show', $quiz) }}" class="px-5 py-4 flex items-center gap-4 flex-wrap hover:bg-slate-50">
            <span class="flex-1 min-w-48">
                <strong class="block text-slate-900">{{ $quiz->title }}</strong>
                <span class="text-xs text-slate-500">{{ $quiz->course->subject->name }}, {{ $quiz->course->classSection->gradeLevel?->name }} {{ $quiz->course->classSection->name }}, {{ $quiz->course->teacher->name }}</span>
            </span>
            <span class="text-xs text-slate-500">{{ $quiz->opens_at->format('d M, g:i A') }} to {{ $quiz->closes_at->format('d M, g:i A') }}</span>
            <span class="text-xs text-slate-500">{{ $quiz->questions_count }} question(s), {{ $quiz->attempts_count }} taken</span>
            <span class="text-xs font-bold {{ $quiz->isOpen() ? 'text-emerald-700' : 'text-slate-500' }}">{{ !$quiz->published_at ? 'Draft' : ($quiz->isOpen() ? 'Open' : ($quiz->hasClosed() ? 'Closed' : 'Not open yet')) }}</span>
        </a>
        @empty
        <p class="p-8 text-center text-slate-500">No quizzes this term.</p>
        @endforelse
    </div>
    {{ $quizzes->links() }}
</div>
@endsection
