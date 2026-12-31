@extends('layouts.app')
@section('title', 'Students in ' . $classSection->name)

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('admin.class-sections') }}" class="text-xs text-primary font-bold hover:underline">Back to class sections</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">{{ $classSection->name }}</h2>
        <p class="text-sm text-slate-500">{{ $classSection->gradeLevel?->name }} • {{ $classSection->academicYear->name }} • {{ $enrolled->count() }} of {{ $classSection->capacity }} places used</p>
    </div>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-1">Add Students</h3>
            <p class="text-xs text-slate-500 mb-4">Shows {{ $classSection->gradeLevel?->name }} students who are not in a section this year.
                @if($classSection->courses_count === 0)
                This section has no courses yet. When you <a href="{{ route('admin.courses') }}" class="text-primary font-bold hover:underline">add a course</a>, its students join it.
                @else
                They join all {{ $classSection->courses_count }} course(s) of the section.
                @endif
            </p>
            <form method="POST" action="{{ route('admin.class-sections.enroll', $classSection) }}" class="space-y-4">
                @csrf
                <x-student-picker :students="$available" />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Add Selected Students</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">Students ({{ $enrolled->count() }})</div>
            @forelse($enrolled as $student)
            <div class="flex items-center px-5 py-3 border-b border-slate-50 last:border-b-0">
                <a href="{{ route('records.show', $student) }}" class="flex-1 hover:text-primary">
                    <p class="font-bold text-sm">{{ $student->user->name }}</p>
                    <p class="text-xs text-slate-500">{{ $student->student_id }}</p>
                </a>
                <form method="POST" action="{{ route('admin.class-sections.remove', [$classSection, $student]) }}" onsubmit="return confirm('Remove this student from the section?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Remove</button>
                </form>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No students in this section.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
