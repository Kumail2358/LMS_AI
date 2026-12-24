@extends('layouts.app')
@section('title', 'Class Register')

@section('content')
@php $colors = ['present' => 'emerald', 'absent' => 'red', 'late' => 'amber', 'excused' => 'blue']; @endphp
<div class="space-y-6">
    <div class="flex items-center gap-4 flex-wrap">
        <a href="{{ route('attendance', ['date' => $date->toDateString()]) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to classes">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div class="flex-1">
            <h2 class="text-xl font-black text-slate-900">{{ $section->gradeLevel?->name }} {{ $section->name }}</h2>
            <p class="text-sm text-slate-500">{{ $date->format('l, d M Y') }}: {{ $records->isEmpty() ? 'not marked yet' : 'already marked, you can correct it' }}</p>
        </div>
        <form method="GET" class="flex gap-2">
            <input type="date" name="date" aria-label="Date" value="{{ $date->toDateString() }}" min="{{ $section->academicYear->start_date->toDateString() }}" max="{{ today()->min($section->academicYear->end_date)->toDateString() }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Open</button>
        </form>
    </div>

    @if($errors->any())<p class="text-red-500 text-sm">{{ $errors->first() }}</p>@endif

    <form method="POST" action="{{ route('attendance.save', $section) }}" class="space-y-5">
        @csrf
        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
            @forelse($students as $student)
            @php $current = old("status.{$student->id}", $records[$student->id]->status ?? 'present'); @endphp
            <div class="px-5 py-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                <div class="flex-1 min-w-40">
                    <p class="text-sm font-bold text-slate-900">{{ $student->user->name }}</p>
                    <p class="text-xs text-slate-500">{{ $student->student_id }}</p>
                </div>
                <div class="flex gap-4">
                    @foreach(\App\Models\DailyAttendance::STATUSES as $status => $label)
                    <label class="flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-{{ $colors[$status] }}-700">
                        <input type="radio" name="status[{{ $student->id }}]" value="{{ $status }}" @checked($current === $status) class="text-{{ $colors[$status] }}-600 focus:ring-{{ $colors[$status] }}-500">
                        {{ $label }}
                    </label>
                    @endforeach
                </div>
                <input type="text" name="remarks[{{ $student->id }}]" maxlength="255" placeholder="Note" aria-label="Note for {{ $student->user->name }}" value="{{ old("remarks.{$student->id}", $records[$student->id]->remarks ?? '') }}"
                       class="w-full sm:w-52 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>
            @empty
            <p class="text-center py-10 text-sm text-slate-400">No students in this section.</p>
            @endforelse
        </div>
        @if($students->isNotEmpty())
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <p class="text-xs text-slate-500">Everyone starts as present. When you mark a student absent for today, their parents get a notification.</p>
            <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save Register</button>
        </div>
        @endif
    </form>
</div>
@endsection
