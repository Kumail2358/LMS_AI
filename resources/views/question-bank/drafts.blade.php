@extends('layouts.app')
@section('title', 'AI Drafts')

@section('content')
@php $bank = [$subject, $gradeLevel]; @endphp
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('question-bank.show', $bank) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to the questions">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $subject->name }}, {{ $gradeLevel->name }}: AI Drafts</h2>
            <p class="text-sm text-slate-500">AI writes questions here. Students can only get the ones that you approve.</p>
        </div>
    </div>

    @if($assistant->isConnected())
    <form method="POST" action="{{ route('question-bank.drafts.store', $bank) }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5"
          onsubmit="const button = this.querySelector('button'); button.disabled = true; button.textContent = 'Writing, up to a minute and a half';">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @csrf
            <x-field name="syllabus_topic_id" label="Topic" placeholder="Whole subject" :options="$topics" />
            <x-field name="type" label="Kind" :options="\App\Models\Question::TYPES" required />
            <x-field name="difficulty" label="Difficulty" :options="\App\Models\Question::DIFFICULTIES" value="medium" required />
            <x-field name="count" label="How many" type="number" min="1" :max="\App\Services\QuestionWriter::MOST" value="5" required />
            <x-field name="marks" label="Marks for each" type="number" min="0.5" max="100" step="0.5" value="1" required />
            <x-field name="language" label="Language" :options="\App\Services\QuestionWriter::LANGUAGES" required />
        </div>
        <div>
            <label for="notes" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Notes for the AI</label>
            <textarea id="notes" name="notes" dir="auto" rows="3" maxlength="3000" placeholder="For example: only word problems, or paste a paragraph from the lesson" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old('notes') }}</textarea>
            @error('notes')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            <p class="text-xs text-slate-500 mt-1">Your choices, these notes and recent questions of this bank are sent to {{ $assistant->providerName() }}. Do not write names of students.</p>
        </div>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 disabled:opacity-60">Write Drafts</button>
    </form>
    @else
    <p class="bg-white rounded-xl border border-slate-200 p-6 text-sm text-slate-500">AI is not switched on for this site yet.</p>
    @endif

    <section class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
        <div class="px-5 py-4">
            <h3 class="font-bold text-slate-900">Waiting for a teacher ({{ $drafts->total() }})</h3>
            <p class="text-sm text-slate-500">AI can be wrong, so check the question and its answer first.</p>
        </div>
        @forelse($drafts as $draft)
        <article class="px-5 py-4 space-y-3">
            <p dir="auto" class="font-bold text-slate-900 whitespace-pre-line break-words">{{ $draft->text }}</p>
            @if($draft->type === 'typed')
            <p dir="auto" class="text-sm text-emerald-700 break-words">Accepts: {{ implode(', ', $draft->answers) }}</p>
            @else
            <ul dir="auto" class="space-y-1 text-sm">
                @foreach($draft->options as $number => $option)
                @php $isRight = in_array($number, $draft->answers, true); @endphp
                <li class="flex items-start gap-2 {{ $isRight ? 'text-emerald-700 font-bold' : 'text-slate-600' }}">
                    <span class="material-symbols-outlined" style="font-size:18px" aria-hidden="true">{{ $isRight ? 'check_circle' : 'radio_button_unchecked' }}</span>
                    <span class="min-w-0 break-words">{{ $option }}@if($isRight)<span class="sr-only"> (right)</span>@endif</span>
                </li>
                @endforeach
            </ul>
            @endif
            @if($draft->explanation)<p dir="auto" class="text-sm text-slate-500 break-words">{{ $draft->explanation }}</p>@endif
            <p class="text-xs text-slate-500">{{ \App\Models\Question::TYPES[$draft->type] }}, {{ strtolower(\App\Models\Question::DIFFICULTIES[$draft->difficulty]) }}, {{ $draft->marks }} mark(s){{ $draft->topic ? ", {$draft->topic->title}" : '' }}</p>
            <div class="flex items-center gap-4 flex-wrap">
                <form method="POST" action="{{ route('question-bank.drafts.approve', [...$bank, $draft]) }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-emerald-600 text-white rounded-xl text-sm font-bold hover:opacity-90">Approve</button>
                </form>
                <a href="{{ route('question-bank.drafts.edit', [...$bank, $draft]) }}" class="text-sm text-primary font-bold hover:underline">Change first</a>
                <form method="POST" action="{{ route('question-bank.drafts.destroy', [...$bank, $draft]) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-sm text-red-600 font-bold hover:underline">Delete</button>
                </form>
            </div>
        </article>
        @empty
        <p class="p-8 text-center text-slate-500">No drafts are waiting.</p>
        @endforelse
    </section>
    {{ $drafts->links() }}
</div>
@endsection
