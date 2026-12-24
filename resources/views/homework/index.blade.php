@extends('layouts.app')
@section('title', 'Homework')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">{{ $student ? "{$student->user->name}: Homework" : 'Homework' }}</h2>
        <p class="text-sm text-slate-500">You get a reminder in the afternoon before homework is due. Your child hands in online work from their own account.</p>
    </div>

    <x-child-tabs :children="$children" :student="$student" route="homework" />

    @if(!$student)
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No students linked to your account.</p>
    @else
    @foreach(['To Do' => $toDo, 'Done and Past' => $past] as $heading => $list)
    <section class="space-y-3">
        <h3 class="font-bold text-slate-900">{{ $heading }} ({{ $list->count() }})</h3>
        @forelse($list as $assignment)
        <article class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-start gap-4 flex-wrap">
            <div class="flex-1 min-w-0">
                <x-homework-state :state="$assignment->state()" />
                <h4 class="font-bold text-slate-900 mt-1">{{ $assignment->title }}</h4>
                <p class="text-xs text-slate-500">{{ $assignment->course->subject->name }}, {{ $assignment->due_date ? 'due ' . $assignment->due_date->format('D d M Y, g:i A') : 'no due date' }}{{ $assignment->online_submission ? '' : ', in the notebook' }}</p>
                @if($assignment->description)<p class="text-sm text-slate-600 mt-2 whitespace-pre-line break-words">{{ $assignment->description }}</p>@endif
                @if($assignment->attachment)<a href="{{ asset('storage/' . $assignment->attachment) }}" target="_blank" class="inline-block mt-2 text-xs text-primary font-bold hover:underline">Open attachment</a>@endif
                @if($assignment->mySubmission)<p class="text-xs text-slate-500 mt-2">Handed in {{ $assignment->mySubmission->submitted_at?->format('d M Y, g:i A') }}{{ $assignment->mySubmission->is_late ? ' (late)' : '' }}</p>@endif
                @if($assignment->mySubmission?->feedback)<p class="text-sm text-slate-700 mt-2 p-3 bg-primary/5 border border-primary/20 rounded-xl"><strong class="block text-xs text-primary">Teacher's feedback</strong>{{ $assignment->mySubmission->feedback }}</p>@endif
            </div>
            @if($assignment->mySubmission?->marks_obtained !== null)
            <p class="text-center"><strong class="block text-2xl font-black text-emerald-600">{{ $assignment->mySubmission->marks_obtained + 0 }}</strong><span class="text-xs text-slate-500">out of {{ $assignment->max_marks + 0 }}</span></p>
            @endif
        </article>
        @empty
        <p class="bg-white rounded-xl border border-slate-200 p-6 text-sm text-slate-500">{{ $heading === 'To Do' ? 'Nothing to do right now.' : 'Nothing yet this term.' }}</p>
        @endforelse
    </section>
    @endforeach
    @endif
</div>
@endsection
