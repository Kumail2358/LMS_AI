@extends('layouts.app')
@section('title', 'Grades — ' . $course->subject->name)

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('teacher.courses') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $course->subject->name }}</h2>
            <p class="text-sm text-slate-500">Gradebook — {{ $course->classSection->name }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('teacher.grades.save', $course) }}" class="space-y-5">
        @csrf

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr>
                            <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase min-w-48">Student</th>
                            @foreach($gradingPeriods as $period)
                            <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-500 uppercase min-w-28">{{ $period }}</th>
                            @endforeach
                            <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-500 uppercase min-w-28">Final %</th>
                            <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-500 uppercase min-w-20">Grade</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($students as $student)
                        @php $sGrades = $grades[$student->id] ?? []; @endphp
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-2">
                                    <div class="size-8 rounded-full bg-primary flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
                                        {{ strtoupper(substr($student->user->name ?? '?', 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="font-bold text-slate-900 text-xs">{{ $student->user->name }}</p>
                                        <p class="text-slate-500 text-[10px]">{{ $student->student_id }}</p>
                                    </div>
                                </div>
                            </td>
                            @foreach($gradingPeriods as $period)
                            @php $g = collect($sGrades)->firstWhere('grading_period', $period); @endphp
                            <td class="px-3 py-3 text-center">
                                <input type="number" name="grades[{{ $student->id }}][{{ $period }}]"
                                       value="{{ $g?->score ?? '' }}" min="0" max="100" step="0.01"
                                       class="w-20 text-center bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-sm focus:ring-2 focus:ring-primary focus:border-primary outline-none"
                                       placeholder="—">
                            </td>
                            @endforeach
                            @php
                            $avg = collect($sGrades)->avg('score');
                            $letter = $avg ? \App\Models\Grade::computeLetterGrade($avg) : '—';
                            $gradeColor = match($letter) {
                                'A+','A','A-' => 'text-emerald-600',
                                'B+','B','B-' => 'text-blue-600',
                                'C+','C','C-' => 'text-amber-600',
                                default => 'text-red-600',
                            };
                            @endphp
                            <td class="px-3 py-3 text-center text-sm font-bold text-slate-700">
                                {{ $avg ? number_format($avg, 1).'%' : '—' }}
                            </td>
                            <td class="px-3 py-3 text-center text-sm font-black {{ $gradeColor }}">{{ $letter }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="10" class="text-center py-12 text-slate-400">No students enrolled.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                <span class="material-symbols-outlined" style="font-size:18px">save</span> Save Grades
            </button>
        </div>
    </form>
</div>
@endsection
