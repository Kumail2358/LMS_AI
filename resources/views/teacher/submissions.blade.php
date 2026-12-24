@extends('layouts.app')
@section('title', 'Submissions — ' . $assignment->title)

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('teacher.assignments', $course) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $assignment->title }}</h2>
            <p class="text-sm text-slate-500">{{ $course->subject->name }} — Submissions</p>
        </div>
        <div class="ml-auto flex items-center gap-3 text-sm text-slate-500">
            <span>{{ $submissions->where('status','submitted')->count() }} submitted</span>
            <span>{{ $submissions->where('status','graded')->count() }} graded</span>
        </div>
    </div>

    {{-- Summary --}}
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-4">
        @php
        $total = $course->enrollments_count ?? 0;
        $subCount = $submissions->count();
        @endphp
        <div class="flex-1 min-w-28 text-center">
            <p class="text-2xl font-black text-slate-900">{{ $subCount }}</p>
            <p class="text-xs text-slate-500">Submitted</p>
        </div>
        <div class="flex-1 min-w-28 text-center">
            <p class="text-2xl font-black text-amber-600">{{ $submissions->where('status','submitted')->count() }}</p>
            <p class="text-xs text-slate-500">Pending Grade</p>
        </div>
        <div class="flex-1 min-w-28 text-center">
            <p class="text-2xl font-black text-emerald-600">{{ $submissions->where('status','graded')->count() }}</p>
            <p class="text-xs text-slate-500">Graded</p>
        </div>
        <div class="flex-1 min-w-28 text-center">
            <p class="text-2xl font-black text-red-500">{{ max(0, $total - $subCount) }}</p>
            <p class="text-xs text-slate-500">Not Submitted</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        @forelse($submissions as $sub)
        @php $isGraded = $sub->status === 'graded'; @endphp
        <div class="border-b border-slate-100 last:border-b-0 p-5">
            <div class="flex items-start gap-4 flex-wrap">
                <div class="flex-1 min-w-48 flex items-center gap-3">
                    <div class="size-10 rounded-full bg-primary flex items-center justify-center text-white text-sm font-bold flex-shrink-0">
                        {{ strtoupper(substr($sub->student->user->name ?? '?', 0, 1)) }}
                    </div>
                    <div>
                        <p class="font-bold text-slate-900">{{ $sub->student->user->name }}</p>
                        <p class="text-xs text-slate-500">{{ $sub->student->student_id }} • Submitted {{ $sub->submitted_at?->diffForHumans() }}</p>
                    </div>
                </div>

                @if($sub->attachment)
                <a href="{{ asset('storage/' . $sub->attachment) }}" target="_blank"
                   class="flex items-center gap-1.5 text-xs text-primary font-bold hover:underline">
                    <span class="material-symbols-outlined" style="font-size:14px">attach_file</span> View File
                </a>
                @endif

                @if($sub->content)
                <button type="button" onclick="document.getElementById('content-{{ $sub->id }}').classList.toggle('hidden')"
                        class="text-xs text-slate-500 hover:text-primary font-bold">
                    View Text
                </button>
                @endif

                {{-- Grade form --}}
                <form method="POST" action="{{ route('teacher.submissions.grade', [$course, $assignment, $sub]) }}"
                      class="flex items-center gap-2 ml-auto">
                    @csrf
                    <input type="number" name="marks_obtained" value="{{ $sub->marks_obtained !== null ? $sub->marks_obtained + 0 : '' }}" required min="0" max="{{ $assignment->max_marks + 0 }}" step="0.5"
                           class="w-20 text-center bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary outline-none"
                           placeholder="Score">
                    <span class="text-xs text-slate-500">/ {{ $assignment->max_marks + 0 }}</span>
                    <input type="text" name="feedback" value="{{ $sub->feedback ?? '' }}"
                           class="w-40 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-primary outline-none"
                           placeholder="Feedback...">
                    <button type="submit" class="px-3 py-2 {{ $isGraded ? 'bg-emerald-600' : 'bg-primary' }} text-white rounded-xl text-xs font-bold hover:opacity-90 transition-opacity">
                        {{ $isGraded ? 'Update' : 'Grade' }}
                    </button>
                </form>
            </div>

            @if($sub->content)
            <div id="content-{{ $sub->id }}" class="hidden mt-3 p-3 bg-slate-50 rounded-lg text-sm text-slate-700">
                {{ $sub->content }}
            </div>
            @endif
        </div>
        @empty
        <div class="text-center py-12 text-slate-400">
            <span class="material-symbols-outlined" style="font-size:48px">assignment_turned_in</span>
            <p class="mt-2">No submissions yet.</p>
        </div>
        @endforelse
    </div>
</div>
@endsection
