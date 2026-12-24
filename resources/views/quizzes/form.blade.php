@extends('layouts.app')
@section('title', $quiz->exists ? 'Edit Quiz' : 'New Quiz')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ $quiz->exists ? route('quizzes.show', $quiz) : route('quizzes') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">{{ $quiz->exists ? 'Edit Quiz' : 'New Quiz' }}</h2>
    </div>

    <form method="POST" action="{{ $quiz->exists ? route('quizzes.update', $quiz) : route('quizzes.store') }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5">
        <div>
            @csrf
            @if($quiz->exists) @method('PUT') @endif
            <x-field name="title" label="Title" :value="$quiz->title" maxlength="150" required />
        </div>
        @if($courses !== null)<x-field name="course_id" label="Course" placeholder="Choose a course" :options="$courses" required />@endif
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="opens_at" label="Opens" type="datetime-local" :value="$quiz->opens_at?->format('Y-m-d\TH:i')" required />
            <x-field name="closes_at" label="Closes" type="datetime-local" :value="$quiz->closes_at?->format('Y-m-d\TH:i')" required />
        </div>
        <div>
            <x-field name="minutes" label="Minutes to finish" type="number" min="1" max="600" :value="$quiz->minutes" />
            <p class="text-xs text-slate-500 mt-1">The clock starts when a student starts. Leave it empty to give everyone until the closing time.{{ $quiz->exists ? ' Changes do not affect students who have already started.' : '' }}</p>
        </div>
        <div>
            <label for="instructions" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Instructions</label>
            <textarea id="instructions" name="instructions" dir="auto" rows="3" maxlength="5000" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old('instructions', $quiz->instructions) }}</textarea>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="shuffle" value="1" @checked($errors->any() ? old('shuffle') : $quiz->shuffle) class="rounded border-slate-300 text-primary focus:ring-primary"> Give each student a different order of questions and options</label>
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Quiz</button>
    </form>
</div>
@endsection
