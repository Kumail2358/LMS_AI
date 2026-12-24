@extends('layouts.app')
@section('title', 'Academic Progress')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-xl font-black text-slate-900">Academic Progress</h2>
            <p class="text-sm text-slate-500">{{ $semester?->name ?? 'Current Semester' }}</p>
        </div>
        @if($student)
        <div class="text-right">
            <p class="text-xs text-slate-500">Student ID</p>
            <p class="font-bold text-slate-900">{{ $student->student_id }}</p>
        </div>
        @endif
    </div>

    {{-- GPA card --}}
    @if($gpa !== null)
    <div class="bg-primary rounded-2xl p-6 text-white">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-white/60 text-xs uppercase font-bold tracking-wider">Semester GPA</p>
                <p class="text-5xl font-black mt-1">{{ number_format($gpa, 2) }}</p>
                <p class="text-white/70 text-sm mt-1">{{ $courseProgress->count() }} courses enrolled</p>
            </div>
            <div class="size-20 rounded-full border-4 border-white/20 flex items-center justify-center">
                <span class="material-symbols-outlined text-white/60" style="font-size:36px">school</span>
            </div>
        </div>
    </div>
    @endif

    {{-- Courses --}}
    <div class="space-y-4">
        @forelse($courseProgress as $item)
        @php
        $course = $item['course'];
        $marks  = $item['grade']?->marks;
        $passed = $marks !== null && $marks >= 50;
        $barColor = $marks === null ? 'bg-slate-300' : ($marks >= 80 ? 'bg-emerald-500' : ($marks >= 50 ? 'bg-blue-500' : 'bg-red-500'));
        @endphp
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-start gap-4 flex-wrap">
                <div class="size-12 rounded-xl bg-primary flex items-center justify-center flex-shrink-0">
                    <span class="material-symbols-outlined text-white">menu_book</span>
                </div>
                <div class="flex-1 min-w-40">
                    <h3 class="font-bold text-slate-900">{{ $course->subject->name }}</h3>
                    <p class="text-xs text-slate-500">{{ $course->teacher->user->name ?? 'TBA' }} • {{ $course->classSection->name }}</p>
                    <div class="mt-3">
                        <div class="flex justify-between text-xs mb-1">
                            <span class="text-slate-500">Marks</span>
                            <span class="font-bold text-slate-700">{{ $marks !== null ? number_format($marks, 1).'%' : 'Not marked yet' }}</span>
                        </div>
                        <div class="h-2 bg-slate-100 rounded-full overflow-hidden">
                            <div class="{{ $barColor }} h-full rounded-full transition-all" style="width: {{ min(100, $marks ?? 0) }}%"></div>
                        </div>
                    </div>
                </div>
                <div class="size-14 rounded-xl border-2 {{ $marks === null ? 'border-slate-200 bg-slate-50 text-slate-400' : ($passed ? 'border-emerald-400 bg-emerald-50 text-emerald-700' : 'border-red-300 bg-red-50 text-red-600') }} flex items-center justify-center text-lg font-black">
                    {{ $item['grade']?->letter_grade ?? '—' }}
                </div>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 text-center">
                <div class="bg-slate-50 rounded-lg p-2">
                    <p class="text-[10px] text-slate-500 uppercase font-bold">Assignments submitted</p>
                    <p class="text-sm font-black text-slate-900">{{ $item['submitted'] }} of {{ $item['assignments'] }}</p>
                </div>
                <div class="bg-slate-50 rounded-lg p-2">
                    <p class="text-[10px] text-slate-500 uppercase font-bold">Attendance</p>
                    <p class="text-sm font-black text-slate-900">{{ $item['attendance_rate'] !== null ? $item['attendance_rate'].'%' : '—' }}</p>
                </div>
            </div>
        </div>
        @empty
        <div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
            <span class="material-symbols-outlined text-slate-300" style="font-size:48px">school</span>
            <p class="text-slate-500 mt-2">No courses enrolled this semester.</p>
        </div>
        @endforelse
    </div>
</div>
@endsection
