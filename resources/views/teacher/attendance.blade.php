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
            <input type="date" name="date" value="{{ request('date', date('Y-m-d')) }}"
                   class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <button type="button" onclick="this.form.submit()"
                    class="px-4 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5 transition-colors">
                Load
            </button>
            <div class="ml-auto flex items-center gap-3 text-sm">
                <button type="button" id="markAllPresent"
                        class="px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold hover:bg-emerald-100 transition-colors">
                    All Present
                </button>
                <button type="button" id="markAllAbsent"
                        class="px-3 py-1.5 bg-red-50 text-red-700 border border-red-200 rounded-lg text-xs font-bold hover:bg-red-100 transition-colors">
                    All Absent
                </button>
            </div>
        </div>

        {{-- Student list --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 grid grid-cols-3 gap-4 text-xs font-bold text-slate-500 uppercase">
                <span class="col-span-1">Student</span>
                <span class="col-span-2">Status</span>
            </div>
            @forelse($students as $student)
            @php $existing = $existingAttendance[$student->id] ?? null; @endphp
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
                <input type="hidden" name="attendance[{{ $student->id }}][student_id]" value="{{ $student->id }}">
                <div class="flex items-center gap-2">
                    @foreach(['present','absent','late','excused'] as $s)
                    @php
                    $colors = ['present'=>'emerald','absent'=>'red','late'=>'amber','excused'=>'blue'];
                    $isChecked = $existing ? $existing->status === $s : $s === 'present';
                    @endphp
                    <label class="flex items-center gap-1 cursor-pointer">
                        <input type="radio" name="attendance[{{ $student->id }}][status]" value="{{ $s }}"
                               {{ $isChecked ? 'checked' : '' }}
                               class="text-{{ $colors[$s] }}-600 focus:ring-{{ $colors[$s] }}-500">
                        <span class="text-xs font-semibold text-{{ $colors[$s] }}-700 hidden sm:inline capitalize">{{ $s }}</span>
                    </label>
                    @endforeach
                </div>
            </div>
            @empty
            <div class="text-center py-12 text-slate-400">
                <span class="material-symbols-outlined" style="font-size:36px">group</span>
                <p class="mt-2 text-sm">No students enrolled.</p>
            </div>
            @endforelse
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                <span class="material-symbols-outlined" style="font-size:18px">save</span> Save Attendance
            </button>
        </div>
    </form>
</div>

<script>
document.getElementById('markAllPresent')?.addEventListener('click', () => {
    document.querySelectorAll('input[type=radio][value=present]').forEach(r => r.checked = true);
});
document.getElementById('markAllAbsent')?.addEventListener('click', () => {
    document.querySelectorAll('input[type=radio][value=absent]').forEach(r => r.checked = true);
});
</script>
@endsection
