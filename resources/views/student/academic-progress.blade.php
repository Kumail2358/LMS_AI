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
                <p class="text-white/70 text-sm mt-1">{{ $courses->count() }} courses enrolled</p>
            </div>
            <div class="size-20 rounded-full border-4 border-white/20 flex items-center justify-center">
                <span class="material-symbols-outlined text-white/60" style="font-size:36px">school</span>
            </div>
        </div>
    </div>
    @endif

    {{-- Courses --}}
    <div class="space-y-4">
        @forelse($courses as $course)
        @php
        $grades = $courseGrades[$course->id] ?? collect();
        $avg = $grades->count() ? $grades->avg('score') : null;
        $letter = $avg !== null ? \App\Models\Grade::computeLetterGrade($avg) : '—';
        $pct = min(100, $avg ?? 0);
        $barColor = $avg === null ? 'bg-slate-300' : ($avg >= 90 ? 'bg-emerald-500' : ($avg >= 80 ? 'bg-blue-500' : ($avg >= 70 ? 'bg-yellow-500' : 'bg-red-500')));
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
                            <span class="text-slate-500">Grade Progress</span>
                            <span class="font-bold text-slate-700">{{ $avg !== null ? number_format($avg,1).'%' : 'N/A' }}</span>
                        </div>
                        <div class="h-2 bg-slate-100 rounded-full overflow-hidden">
                            <div class="{{ $barColor }} h-full rounded-full transition-all" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>
                </div>
                <div class="text-center">
                    <div class="size-14 rounded-xl border-2 {{ $avg !== null && $avg >= 75 ? 'border-emerald-400 bg-emerald-50' : ($avg !== null ? 'border-red-300 bg-red-50' : 'border-slate-200 bg-slate-50') }} flex items-center justify-center">
                        <span class="text-lg font-black {{ $avg !== null && $avg >= 75 ? 'text-emerald-700' : ($avg !== null ? 'text-red-600' : 'text-slate-400') }}">{{ $letter }}</span>
                    </div>
                </div>
            </div>

            {{-- Grade breakdown --}}
            @if($grades->count() > 0)
            <div class="mt-4 grid grid-cols-3 md:grid-cols-6 gap-2">
                @foreach($grades->groupBy('grading_period') as $period => $periodGrades)
                <div class="bg-slate-50 rounded-lg p-2 text-center">
                    <p class="text-[10px] text-slate-500 uppercase font-bold">{{ $period }}</p>
                    <p class="text-sm font-black text-slate-900">{{ number_format($periodGrades->avg('score'), 0) }}%</p>
                </div>
                @endforeach
            </div>
            @endif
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
