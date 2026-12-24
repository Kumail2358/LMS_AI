@extends('layouts.app')
@section('title', 'My Courses')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">My Courses</h2>
        <p class="text-sm text-slate-500">{{ $courses->first()?->semester->name ?? 'Current Semester' }}</p>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($courses as $course)
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden hover:shadow-md transition-shadow">
            {{-- Color header --}}
            <div class="h-2 bg-primary"></div>
            <div class="p-5">
                <div class="flex items-start justify-between gap-3 mb-3">
                    <div class="size-11 rounded-xl bg-primary/10 flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-primary">menu_book</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="font-bold text-slate-900 truncate">{{ $course->subject->name }}</h3>
                        <p class="text-xs text-slate-500">{{ $course->subject->code ?? '' }} • {{ $course->classSection->name }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-2 text-center mb-4">
                    <div class="bg-slate-50 rounded-lg p-2">
                        <p class="text-xs text-slate-500">Students</p>
                        <p class="font-bold text-slate-900">{{ $course->enrollments_count ?? 0 }}</p>
                    </div>
                    <div class="bg-slate-50 rounded-lg p-2">
                        <p class="text-xs text-slate-500">Assignments</p>
                        <p class="font-bold text-slate-900">{{ $course->assignments_count ?? 0 }}</p>
                    </div>
                    <div class="bg-amber-50 rounded-lg p-2">
                        <p class="text-xs text-amber-600">Pending</p>
                        <p class="font-bold text-amber-700">{{ $course->pending_submissions ?? 0 }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <a href="{{ route('teacher.attendance', $course) }}"
                       class="flex items-center justify-center gap-1.5 py-2.5 border border-primary text-primary text-xs font-bold rounded-lg hover:bg-primary/5 transition-colors">
                        <span class="material-symbols-outlined" style="font-size:14px">fact_check</span> Attendance
                    </a>
                    <a href="{{ route('teacher.grades', $course) }}"
                       class="flex items-center justify-center gap-1.5 py-2.5 bg-primary text-white text-xs font-bold rounded-lg hover:opacity-90 transition-opacity">
                        <span class="material-symbols-outlined" style="font-size:14px">grade</span> Grades
                    </a>
                    @can('feature', 'homework')
                    <a href="{{ route('teacher.assignments', $course) }}"
                       class="flex items-center justify-center gap-1.5 py-2.5 border border-slate-200 text-slate-600 text-xs font-bold rounded-lg hover:bg-slate-50 transition-colors">
                        <span class="material-symbols-outlined" style="font-size:14px">assignment</span> Assignments
                    </a>
                    @endcan
                    <a href="{{ route('teacher.course.students', $course) }}"
                       class="flex items-center justify-center gap-1.5 py-2.5 border border-slate-200 text-slate-600 text-xs font-bold rounded-lg hover:bg-slate-50 transition-colors">
                        <span class="material-symbols-outlined" style="font-size:14px">group</span> Students
                    </a>
                </div>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-xl border border-slate-200 p-12 text-center">
            <span class="material-symbols-outlined text-slate-300" style="font-size:48px">menu_book</span>
            <p class="text-slate-500 mt-2">No courses assigned for this semester.</p>
        </div>
        @endforelse
    </div>
</div>
@endsection
