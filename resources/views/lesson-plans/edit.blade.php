@extends('layouts.app')
@section('title', 'Lesson')

@section('content')
@php
$class   = [$subject, $gradeLevel];
$content = $lesson->content;
$area    = 'w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none';
$label   = 'block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider';
// Two empty places at the end for the teacher's own.
$places  = fn (array $rows, int $most) => range(0, min(count($rows) + 2, $most) - 1);
@endphp
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div class="flex items-center gap-4">
            <a href="{{ route('lesson-plans', $class) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to the lessons">
                <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
            </a>
            <div>
                <h2 class="text-xl font-black text-slate-900">Lesson</h2>
                <p class="text-sm text-slate-500">{{ $subject->name }}, {{ $gradeLevel->name }}</p>
            </div>
        </div>
        @if($lesson->checked_at)
        <div class="flex gap-2">
            @if($content['slides'])<a href="{{ route('lesson-plans.slides', [...$class, $lesson]) }}" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Show Slides</a>@endif
            <a href="{{ route('lesson-plans.print', [...$class, $lesson]) }}" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Print</a>
        </div>
        @endif
    </div>

    @if($errors->any())
    <p class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">Nothing was saved. {{ $errors->first() }}</p>
    @elseif(!$lesson->checked_at)
    <p class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">AI wrote this and it can be wrong. Read it and change what you want. After you save it, you can print it and show the slides.</p>
    @endif

    <form method="POST" action="{{ route('lesson-plans.update', [...$class, $lesson]) }}" class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5">
            <div class="grid sm:grid-cols-4 gap-4">
                @csrf @method('PUT')
                <div class="sm:col-span-3"><x-field name="title" label="Title" maxlength="255" dir="auto" :value="$lesson->title" required /></div>
                <x-field name="minutes" label="Minutes" type="number" min="10" max="180" :value="$lesson->minutes" required />
            </div>
            @foreach(['goals' => 'Goals, one on each line', 'materials' => 'What to bring, one on each line'] as $name => $text)
            <div>
                <label for="{{ $name }}" class="{{ $label }}">{{ $text }}</label>
                <textarea id="{{ $name }}" name="{{ $name }}" dir="auto" rows="3" maxlength="5000" class="{{ $area }}">{{ old($name, implode("\n", $content[$name])) }}</textarea>
            </div>
            @endforeach
        </div>

        <fieldset class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5">
            <div>
                <h3 class="font-bold text-slate-900">Steps</h3>
                <p class="text-sm {{ $lesson->stepMinutes() === $lesson->minutes ? 'text-slate-500' : 'text-red-600' }}">They take {{ $lesson->stepMinutes() }} of {{ $lesson->minutes }} minutes. To remove a step, empty it.</p>
            </div>
            @foreach($places($content['steps'], \App\Models\LessonPlan::MAX_STEPS) as $i)
            @php $step = $content['steps'][$i] ?? ['title' => '', 'minutes' => '', 'text' => '']; @endphp
            <div class="space-y-2">
                <div class="flex gap-2">
                    <input type="text" name="steps[{{ $i }}][title]" dir="auto" aria-label="Step {{ $i + 1 }}" placeholder="Step {{ $i + 1 }}" value="{{ old("steps.{$i}.title", $step['title']) }}" maxlength="255" class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-bold">
                    <input type="number" name="steps[{{ $i }}][minutes]" aria-label="Minutes of step {{ $i + 1 }}" placeholder="Min" value="{{ old("steps.{$i}.minutes", $step['minutes']) }}" min="0" max="180" class="w-20 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-sm">
                </div>
                <textarea name="steps[{{ $i }}][text]" dir="auto" aria-label="What happens in step {{ $i + 1 }}" rows="{{ $step['text'] === '' ? 2 : 5 }}" maxlength="5000" class="{{ $area }}">{{ old("steps.{$i}.text", $step['text']) }}</textarea>
            </div>
            @endforeach
            <div>
                <label for="homework" class="{{ $label }}">Homework</label>
                <textarea id="homework" name="homework" dir="auto" rows="3" maxlength="5000" class="{{ $area }}">{{ old('homework', $content['homework']) }}</textarea>
            </div>
        </fieldset>

        <fieldset class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5">
            <div>
                <h3 class="font-bold text-slate-900">Slides</h3>
                <p class="text-sm text-slate-500">One point on each line. Only you see the notes. To remove a slide, empty its title and points.</p>
            </div>
            @foreach($places($content['slides'], \App\Models\LessonPlan::MAX_SLIDES) as $i)
            @php $slide = $content['slides'][$i] ?? ['title' => '', 'points' => [], 'notes' => '']; @endphp
            <div class="space-y-2">
                <input type="text" name="slides[{{ $i }}][title]" dir="auto" aria-label="Title of slide {{ $i + 1 }}" placeholder="Slide {{ $i + 1 }}" value="{{ old("slides.{$i}.title", $slide['title']) }}" maxlength="255" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-bold">
                <div class="grid sm:grid-cols-2 gap-2">
                    <textarea name="slides[{{ $i }}][points]" dir="auto" aria-label="Points of slide {{ $i + 1 }}" placeholder="Points" rows="{{ $slide['points'] ? 5 : 2 }}" maxlength="3000" class="{{ $area }}">{{ old("slides.{$i}.points", implode("\n", $slide['points'])) }}</textarea>
                    <textarea name="slides[{{ $i }}][notes]" dir="auto" aria-label="Notes for slide {{ $i + 1 }}" placeholder="Notes for you" rows="{{ $slide['points'] ? 5 : 2 }}" maxlength="3000" class="{{ $area }}">{{ old("slides.{$i}.notes", $slide['notes']) }}</textarea>
                </div>
            </div>
            @endforeach
        </fieldset>

        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">{{ $lesson->checked_at ? 'Save Lesson' : 'I Have Checked It, Save' }}</button>
    </form>

    <form method="POST" action="{{ route('lesson-plans.destroy', [...$class, $lesson]) }}" onsubmit="return confirm('Delete this lesson and its slides?')" class="text-center">
        @csrf @method('DELETE')
        <button type="submit" class="text-sm text-red-600 font-bold hover:underline">Delete Lesson</button>
    </form>
</div>
@endsection
