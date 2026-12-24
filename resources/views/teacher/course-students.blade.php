@extends('layouts.app')
@section('title', 'Students — ' . $course->subject->name)

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('teacher.courses') }}" class="text-xs text-primary font-bold hover:underline">Back to my courses</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">{{ $course->subject->name }}</h2>
        <p class="text-sm text-slate-500">{{ $course->classSection->name }} • {{ $students->count() }} student(s)</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase">
                <tr>
                    <th class="text-left px-5 py-3.5">Student</th>
                    <th class="text-center px-3 py-3.5">Attendance</th>
                    <th class="text-center px-3 py-3.5">Marks</th>
                    <th class="px-5 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($students as $student)
                @php $grade = $student->grades->first(); @endphp
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-4">
                        <p class="font-bold text-slate-900">{{ $student->user->name }}</p>
                        <p class="text-xs text-slate-500">{{ $student->student_id }}</p>
                    </td>
                    <td class="px-3 py-4 text-center">{{ isset($attendanceSummary[$student->id]) ? $attendanceSummary[$student->id].'%' : '—' }}</td>
                    <td class="px-3 py-4 text-center">{{ $grade?->marks !== null ? number_format($grade->marks, 1).'% ('.$grade->letter_grade.')' : '—' }}</td>
                    <td class="px-5 py-4 text-right">
                        <a href="{{ route('records.show', $student) }}" class="text-xs text-primary font-bold hover:underline">Record</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-12 text-slate-400">No students enrolled.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
