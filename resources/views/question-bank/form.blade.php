@extends('layouts.app')
@php
$isDraft = $question instanceof \App\Models\QuestionDraft;
$title   = $isDraft ? 'Check Question' : ($question->exists ? 'Edit Question' : 'Add Question');
$bank    = [$subject, $gradeLevel];
@endphp
@section('title', $title)

@section('content')
@php
$area    = 'w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none';
$label   = 'block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider';
$isTyped = $question->type === 'typed';
$right   = array_map('intval', $errors->any() ? old('right', []) : ($isTyped ? [] : $question->answers));
@endphp
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route($isDraft ? 'question-bank.drafts' : 'question-bank.show', $bank) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to the questions">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $title }}</h2>
            <p class="text-sm text-slate-500">{{ $subject->name }}, {{ $gradeLevel->name }}</p>
        </div>
    </div>

    <form method="POST" action="{{ match (true) { $isDraft => route('question-bank.drafts.update', [...$bank, $question]), $question->exists => route('question-bank.update', [...$bank, $question]), default => route('question-bank.store', $bank) } }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5">
        <div>
            @csrf
            @if($question->exists) @method('PUT') @endif
            <label for="text" class="{{ $label }}">Question *</label>
            <textarea id="text" name="text" dir="auto" rows="3" maxlength="5000" required class="{{ $area }}">{{ old('text', $question->text) }}</textarea>
            @error('text')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>

        <x-field name="type" label="Kind" :options="\App\Models\Question::TYPES" :value="$question->type" required />

        <fieldset id="choices">
            <legend class="{{ $label }}">Options. Tick what is right</legend>
            <div class="space-y-2">
                @for($i = 0; $i < \App\Models\Question::MAX_OPTIONS; $i++)
                <div class="flex items-center gap-3">
                    <input type="checkbox" name="right[]" value="{{ $i }}" aria-label="Option {{ $i + 1 }} is right" @checked(in_array($i, $right, true)) class="size-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    <input type="text" name="options[{{ $i }}]" dir="auto" aria-label="Option {{ $i + 1 }}" value="{{ old("options.{$i}", $question->options[$i] ?? '') }}" maxlength="500" class="flex-1 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                </div>
                @endfor
            </div>
            <p class="text-xs text-slate-500 mt-2">For true or false, write True and False and leave the rest empty.</p>
            @foreach(['options', 'right'] as $field) @error($field)<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror @endforeach
        </fieldset>

        <div id="typed">
            <label for="accepted" class="{{ $label }}">Answers to accept, one on each line</label>
            <textarea id="accepted" name="accepted" dir="auto" rows="3" maxlength="2000" class="{{ $area }}">{{ old('accepted', $isTyped ? implode("\n", $question->answers) : '') }}</textarea>
            <p class="text-xs text-slate-500 mt-1">Capital letters and extra spaces do not matter. Add other spellings you would accept.</p>
            @error('accepted')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="grid sm:grid-cols-3 gap-4">
            <x-field name="syllabus_topic_id" label="Topic" placeholder="No topic" :options="$topics" :value="$question->syllabus_topic_id" />
            <x-field name="difficulty" label="Difficulty" :options="\App\Models\Question::DIFFICULTIES" :value="$question->difficulty" required />
            <x-field name="marks" label="Marks" type="number" min="0.5" max="100" step="0.5" :value="$question->marks" required />
        </div>

        <div>
            <label for="explanation" class="{{ $label }}">Explanation</label>
            <textarea id="explanation" name="explanation" dir="auto" rows="2" maxlength="5000" placeholder="Shown with the right answer after the quiz closes" class="{{ $area }}">{{ old('explanation', $question->explanation) }}</textarea>
        </div>

        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">{{ $isDraft ? 'Save and Approve' : 'Save Question' }}</button>
    </form>
</div>
<script>
(() => {
    const type = document.getElementById('field-type');
    const show = () => {
        document.getElementById('choices').hidden = type.value === 'typed';
        document.getElementById('typed').hidden = type.value !== 'typed';
    };
    type.addEventListener('change', show);
    show();
})();
</script>
@endsection
