@extends('layouts.app')
@section('title', 'Assignments — ' . $course->subject->name)

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div class="flex items-center gap-4">
            <a href="{{ route('teacher.courses') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
                <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
            </a>
            <div>
                <h2 class="text-xl font-black text-slate-900">Assignments</h2>
                <p class="text-sm text-slate-500">{{ $course->subject->name }} — {{ $course->classSection->name }}</p>
            </div>
        </div>
        <a href="{{ route('teacher.assignments.create', $course) }}"
           class="flex items-center gap-2 px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined" style="font-size:16px">add</span> New Assignment
        </a>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($assignments as $assignment)
        @php
        $overdue  = $assignment->isOverdue();
        $dueSoon  = $assignment->due_date && !$overdue && now()->diffInHours($assignment->due_date) <= 24;
        $pending  = $assignment->submissions->where('status', 'submitted')->count();
        @endphp
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 hover:shadow-md transition-shadow">
            <div class="flex items-start justify-between gap-2 mb-3">
                <div class="flex-1">
                    <div class="flex items-center gap-2 mb-1">
                        @if($overdue)
                        <span class="text-[10px] font-black uppercase px-1.5 py-0.5 bg-red-50 text-red-600 border border-red-200 rounded">Closed</span>
                        @elseif($dueSoon)
                        <span class="text-[10px] font-black uppercase px-1.5 py-0.5 bg-amber-50 text-amber-600 border border-amber-200 rounded">Due Soon</span>
                        @endif
                    </div>
                    <h3 class="font-bold text-slate-900">{{ $assignment->title }}</h3>
                    <p class="text-xs text-slate-500 mt-0.5">{{ $assignment->due_date ? 'Due '.$assignment->due_date->format('M d, Y g:i A') : 'No due date' }}</p>
                </div>
                <div class="flex gap-1">
                    <a href="{{ route('teacher.assignments.edit', [$course, $assignment]) }}"
                       class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-primary transition-colors">
                        <span class="material-symbols-outlined" style="font-size:16px">edit</span>
                    </a>
                    <form method="POST" action="{{ route('teacher.assignments.delete', [$course, $assignment]) }}"
                          onsubmit="return confirm('Delete this assignment?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-red-500 transition-colors">
                            <span class="material-symbols-outlined" style="font-size:16px">delete</span>
                        </button>
                    </form>
                </div>
            </div>

            @if($assignment->description)
            <p class="text-sm text-slate-600 mb-3 line-clamp-2">{{ $assignment->description }}</p>
            @endif

            <div class="flex items-center justify-between text-xs">
                <div class="flex items-center gap-3 text-slate-500">
                    <span>{{ $assignment->submissions->count() }} / {{ $course->enrollments_count ?? 0 }} submitted</span>
                    @if($pending > 0)
                    <span class="font-bold text-amber-600">{{ $pending }} to grade</span>
                    @endif
                </div>
                <a href="{{ route('teacher.submissions', [$course, $assignment]) }}"
                   class="text-primary font-bold hover:underline flex items-center gap-1">
                    View <span class="material-symbols-outlined" style="font-size:12px">arrow_forward</span>
                </a>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-xl border border-slate-200 p-12 text-center">
            <span class="material-symbols-outlined text-slate-300" style="font-size:48px">assignment</span>
            <p class="text-slate-500 mt-2">No assignments yet. Create one to get started.</p>
        </div>
        @endforelse
    </div>
</div>
@endsection
