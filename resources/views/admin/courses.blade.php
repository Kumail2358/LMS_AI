@extends('layouts.app')
@section('title', 'Courses')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Courses</h2>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Course</h3>
            <form method="POST" action="{{ route('admin.courses.store') }}" class="space-y-4">
                @csrf
                <p class="text-xs text-slate-500">A course is one subject taught to one class section by one teacher.</p>
                <x-field name="class_section_id" label="Class section" placeholder="Choose a section" :options="$classSections->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.$s->academicYear->name.')'])" required />
                <x-field name="subject_id" label="Subject" placeholder="Choose a subject" :options="$subjects->pluck('name', 'id')" required />
                <x-field name="teacher_id" label="Teacher" placeholder="Choose a teacher" :options="$teachers->mapWithKeys(fn ($t) => [$t->id => $t->name])" required />
                <x-field name="semester_id" label="Semester" placeholder="Choose a semester" :options="$semesters->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.$s->academicYear->name.')'])" :value="$semesters->firstWhere('is_current', true)?->id" required />
                <x-field name="room" label="Room" />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Add Course</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">All Courses ({{ $courses->count() }})</div>
            @forelse($courses as $course)
            <div class="flex items-center px-5 py-4 border-b border-slate-50 last:border-b-0">
                <div class="flex-1">
                    <p class="font-bold text-slate-900">{{ $course->subject->name }} • {{ $course->classSection->name }}</p>
                    <p class="text-xs text-slate-500">{{ $course->teacher->name }} • {{ $course->semester->name }} • {{ $course->students_count }} student(s)</p>
                </div>
                <a href="{{ route('admin.class-sections.students', $course->classSection) }}" class="text-xs text-primary font-bold hover:underline">Students</a>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No courses yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
