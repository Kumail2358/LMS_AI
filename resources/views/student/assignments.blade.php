@extends('layouts.app')
@section('title', 'Assignments')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">My Assignments</h2>

    {{-- Filter tabs --}}
    <div class="flex gap-2 flex-wrap">
        @foreach(['all','pending','submitted','graded'] as $tab)
        <a href="{{ route('student.assignments', ['filter' => $tab]) }}"
           class="px-4 py-2 rounded-xl text-sm font-bold transition-colors {{ request('filter', 'all') == $tab ? 'bg-primary text-white shadow-lg shadow-primary/30' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary hover:text-primary' }}">
            {{ ucfirst($tab) }}
        </a>
        @endforeach
    </div>

    <div class="space-y-3">
        @forelse($assignments as $assignment)
        @php
        $status = $assignment->mySubmission?->status ?? 'not_submitted';
        $due = $assignment->due_date;
        $overdue = $assignment->isOverdue() && $status === 'not_submitted';
        $urgent = $due && !$overdue && now()->diffInHours($due) <= 24 && $status === 'not_submitted';
        $canSubmit = $status !== 'graded' && (!$assignment->isOverdue() || $assignment->allow_late_submission);
        $statusConfig = [
            'graded'        => ['bg'=>'bg-emerald-50 text-emerald-700 border-emerald-200','label'=>'Graded'],
            'submitted'     => ['bg'=>'bg-blue-50 text-blue-700 border-blue-200',          'label'=>'Submitted'],
            'not_submitted' => $overdue
                               ? ['bg'=>'bg-red-50 text-red-700 border-red-200',           'label'=>'Overdue']
                               : ['bg'=>'bg-amber-50 text-amber-700 border-amber-200',     'label'=>'Pending'],
        ];
        $sc = $statusConfig[$status] ?? $statusConfig['submitted'];
        @endphp
        <div class="bg-white rounded-xl border {{ $urgent ? 'border-amber-300' : 'border-slate-200' }} p-5 shadow-sm">
            <div class="flex items-start gap-4 flex-wrap">
                <div class="flex-1">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black border uppercase {{ $sc['bg'] }}">{{ $sc['label'] }}</span>
                        @if($urgent)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black border uppercase bg-amber-50 text-amber-700 border-amber-200">URGENT</span>
                        @endif
                        <span class="text-[10px] text-slate-400 uppercase font-bold">{{ str_replace('_', ' ', $assignment->type) }}</span>
                    </div>
                    <h3 class="font-bold text-slate-900">{{ $assignment->title }}</h3>
                    <p class="text-xs text-slate-500 mt-0.5">{{ $assignment->course->subject->name }} • {{ $due ? 'Due '.$due->format('M d, Y g:i A') : 'No due date' }}</p>
                    @if($assignment->description)
                    <p class="text-sm text-slate-600 mt-2 line-clamp-2">{{ $assignment->description }}</p>
                    @endif
                    @if($assignment->attachment)
                    <a href="{{ asset('storage/' . $assignment->attachment) }}" target="_blank" class="inline-block mt-2 text-xs text-primary font-bold hover:underline">Open attachment</a>
                    @endif
                </div>

                @if($assignment->mySubmission?->marks_obtained !== null)
                <div class="text-center">
                    <p class="text-2xl font-black text-emerald-600">{{ $assignment->mySubmission->marks_obtained + 0 }}</p>
                    <p class="text-xs text-slate-500">/ {{ $assignment->max_marks + 0 }}</p>
                </div>
                @endif

                @if($canSubmit)
                <button type="button"
                        onclick="document.getElementById('submit-form-{{ $assignment->id }}').classList.toggle('hidden')"
                        class="px-4 py-2.5 bg-primary text-white rounded-xl text-xs font-bold hover:opacity-90 transition-opacity flex items-center gap-1 self-start">
                    <span class="material-symbols-outlined" style="font-size:14px">upload</span> {{ $status === 'submitted' ? 'Resubmit' : 'Submit' }}
                </button>
                @endif
            </div>

            {{-- Submit form --}}
            @if($canSubmit)
            <div id="submit-form-{{ $assignment->id }}" class="hidden mt-4 pt-4 border-t border-slate-100">
                <form method="POST" action="{{ route('student.assignments.submit', $assignment) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <textarea name="content" rows="3"
                              class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                              placeholder="Your answer or notes..."></textarea>
                    <div class="flex gap-3 items-center">
                        <label class="flex items-center gap-2 px-4 py-2.5 border border-slate-200 rounded-xl text-xs text-slate-600 cursor-pointer hover:border-primary hover:text-primary transition-colors">
                            <span class="material-symbols-outlined" style="font-size:14px">attach_file</span>
                            <input type="file" name="attachment" class="hidden" onchange="this.nextElementSibling.textContent = this.files[0]?.name ?? 'Attach File'"><span>Attach File</span>
                        </label>
                        <button type="submit" class="px-6 py-2.5 bg-primary text-white rounded-xl text-xs font-bold hover:opacity-90 transition-opacity flex items-center gap-1">
                            <span class="material-symbols-outlined" style="font-size:14px">send</span> Submit Assignment
                        </button>
                    </div>
                </form>
            </div>
            @endif

            @if($assignment->mySubmission?->feedback)
            <div class="mt-3 p-3 bg-primary/5 border border-primary/20 rounded-xl">
                <p class="text-xs font-bold text-primary mb-1">Teacher Feedback</p>
                <p class="text-sm text-slate-700">{{ $assignment->mySubmission->feedback }}</p>
            </div>
            @endif
        </div>
        @empty
        <div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
            <span class="material-symbols-outlined text-slate-300" style="font-size:48px">assignment</span>
            <p class="text-slate-500 mt-2">No assignments found.</p>
        </div>
        @endforelse
    </div>
</div>
@endsection
