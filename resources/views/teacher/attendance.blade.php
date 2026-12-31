@extends('layouts.app')
@section('title', 'Mark Attendance — ' . $course->subject->name)

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('teacher.courses') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $course->subject->name }}</h2>
            <p class="text-sm text-slate-500">{{ $course->classSection->name }} — Mark Attendance</p>
        </div>
    </div>

    <form method="POST" action="{{ route('teacher.attendance.save', $course) }}" class="space-y-5">
        @csrf

        {{-- Date selector --}}
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center gap-4">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">calendar_today</span>
                <label class="text-sm font-bold text-slate-700">Attendance Date:</label>
            </div>
            <input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}"
                   class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <button type="button" onclick="location.href = '{{ route('teacher.attendance', $course) }}?date=' + this.form.date.value"
                    class="px-4 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5 transition-colors">
                Load
            </button>
            <div class="ml-auto flex items-center gap-3 text-sm">
                <button type="button" data-set-status="present"
                        class="px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold hover:bg-emerald-100 transition-colors">
                    All Present
                </button>
                <button type="button" data-set-status="absent"
                        class="px-3 py-1.5 bg-red-50 text-red-700 border border-red-200 rounded-lg text-xs font-bold hover:bg-red-100 transition-colors">
                    All Absent
                </button>
            </div>
        </div>

        {{-- Student list --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 flex justify-between gap-4 text-xs font-bold text-slate-500 uppercase">
                <span>Student</span>
                <span class="w-28 text-center">Status</span>
            </div>
            @forelse($students as $student)
            @php $existing = $existingAttendance[$student->id] ?? 'present'; @endphp
            <div class="px-5 py-4 border-b border-slate-50 last:border-b-0 flex items-center gap-4">
                <div class="flex-1 flex items-center gap-3">
                    <div class="size-9 rounded-full bg-primary flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
                        {{ strtoupper(substr($student->user->name ?? '?', 0, 1)) }}
                    </div>
                    <div>
                        <p class="text-sm font-bold text-slate-900">{{ $student->user->name }}</p>
                        <p class="text-xs text-slate-500">{{ $student->student_id }}</p>
                    </div>
                </div>
                <div><x-status-button :name="'attendance[' . $student->id . ']'" :value="$existing" :cycle="\App\Models\DailyAttendance::STATUSES" :person="$student->user->name" /></div>
            </div>
            @empty
            <div class="text-center py-12 text-slate-400">
                <span class="material-symbols-outlined" style="font-size:36px">group</span>
                <p class="mt-2 text-sm">No students enrolled.</p>
            </div>
            @endforelse
        </div>

        <div class="flex items-center justify-between gap-4 flex-wrap">
            <p class="text-xs text-slate-500">Everyone starts as present. Click the button to change it to late, absent, on leave and back to present.</p>
            <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                <span class="material-symbols-outlined" style="font-size:18px">save</span> Save Attendance
            </button>
        </div>
    </form>
</div>

@endsection
