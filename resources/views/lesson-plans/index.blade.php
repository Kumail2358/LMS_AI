@extends('layouts.app')
@section('title', 'AI Lessons')

@section('content')
@php $class = [$subject, $gradeLevel]; @endphp
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('teaching-plan') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to the teaching plan">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $subject->name }}, {{ $gradeLevel->name }}: AI Lessons</h2>
            <p class="text-sm text-slate-500">AI writes a lesson plan and slides. You check them before you use them.</p>
        </div>
    </div>

    @if($assistant->isConnected())
    <form method="POST" action="{{ route('lesson-plans.store', $class) }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5"
          onsubmit="const button = this.querySelector('button'); button.disabled = true; button.textContent = 'Writing, up to a minute and a half';">
        <div class="grid sm:grid-cols-2 gap-4">
            @csrf
            <x-field name="syllabus_topic_id" label="Topic from the syllabus" placeholder="Choose a topic" :options="$topics" :value="request('syllabus_topic_id')" />
            <x-field name="topic" label="Or your own topic" maxlength="255" dir="auto" />
        </div>
        <div class="grid sm:grid-cols-3 gap-4">
            <x-field name="minutes" label="Minutes" type="number" min="10" max="180" value="40" required />
            <x-field name="slides" label="Slides" type="number" min="0" :max="\App\Services\LessonWriter::MAX_SLIDES" value="6" required />
            <x-field name="language" label="Language" :options="\App\Services\QuestionWriter::LANGUAGES" required />
        </div>
        <div>
            <label for="notes" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Notes for the AI</label>
            <textarea id="notes" name="notes" dir="auto" rows="3" maxlength="3000" placeholder="For example: students find this hard, use examples from cricket, or paste a page of the book" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old('notes') }}</textarea>
            @error('notes')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            <p class="text-xs text-slate-500 mt-1">Your choices, these notes and earlier topics of the syllabus are sent to {{ $assistant->providerName() }}. Do not write names of students.</p>
        </div>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 disabled:opacity-60">Write Lesson</button>
    </form>
    @else
    <p class="bg-white rounded-xl border border-slate-200 p-6 text-sm text-slate-500">AI is not switched on for this site yet.</p>
    @endif

    <section class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
        <h3 class="px-5 py-4 font-bold text-slate-900">Lessons ({{ $lessons->total() }})</h3>
        @forelse($lessons as $lesson)
        <article class="px-5 py-4 flex items-center justify-between gap-4 flex-wrap">
            <div class="min-w-0">
                <a href="{{ route('lesson-plans.edit', [...$class, $lesson]) }}" dir="auto" class="font-bold text-slate-900 hover:text-primary break-words">{{ $lesson->title }}</a>
                <p class="text-xs text-slate-500">{{ $lesson->minutes }} minutes, {{ count($lesson->content['slides']) }} slide(s), {{ $lesson->author->name ?? 'Deleted account' }}, {{ $lesson->created_at->format('d M Y') }}</p>
            </div>
            @if($lesson->checked_at)
            <div class="flex gap-4 text-sm font-bold text-primary">
                @if($lesson->content['slides'])<a href="{{ route('lesson-plans.slides', [...$class, $lesson]) }}" class="hover:underline">Show slides</a>@endif
                <a href="{{ route('lesson-plans.print', [...$class, $lesson]) }}" class="hover:underline">Print</a>
            </div>
            @else
            <a href="{{ route('lesson-plans.edit', [...$class, $lesson]) }}" class="px-3 py-1 rounded-full bg-amber-50 text-amber-800 text-xs font-bold">Check it first</a>
            @endif
        </article>
        @empty
        <p class="p-8 text-center text-slate-500">No lessons yet.</p>
        @endforelse
    </section>
    {{ $lessons->links() }}
</div>
@endsection
