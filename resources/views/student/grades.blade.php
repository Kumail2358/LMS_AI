@extends('layouts.app')
@section('title', 'My Grades')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-xl font-black text-slate-900">My Grades</h2>
            <p class="text-sm text-slate-500">{{ $semester?->name ?? 'Current Semester' }}</p>
        </div>
        @if($gpa !== null)
        <div class="bg-primary text-white rounded-xl px-4 py-2 text-center shadow-lg shadow-primary/30">
            <p class="text-xs text-white/70">GPA</p>
            <p class="text-2xl font-black">{{ number_format($gpa, 2) }}</p>
        </div>
        @endif
    </div>

    {{-- Summary chart --}}
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-4">Grade Distribution</h3>
        <div class="flex items-end gap-3 h-24">
            @php
            $letters = ['A'=>0,'B'=>0,'C'=>0,'D'=>0,'F'=>0];
            foreach($courseGrades as $grade) {
                $a = $grade['average'];
                if($a===null) continue;
                if($a>=90) $letters['A']++;
                elseif($a>=80) $letters['B']++;
                elseif($a>=70) $letters['C']++;
                elseif($a>=60) $letters['D']++;
                else $letters['F']++;
            }
            $max = max(1, max($letters));
            $barColors = ['A'=>'bg-emerald-500','B'=>'bg-blue-500','C'=>'bg-yellow-500','D'=>'bg-orange-500','F'=>'bg-red-500'];
            @endphp
            @foreach($letters as $l => $count)
            <div class="flex-1 flex flex-col items-center gap-1">
                <span class="text-xs font-bold text-slate-700">{{ $count }}</span>
                <div class="{{ $barColors[$l] }} w-full rounded-t-lg transition-all" style="height: {{ $count > 0 ? round($count/$max*100).'%' : '4px' }}"></div>
                <span class="text-xs font-black text-slate-500">{{ $l }}</span>
            </div>
            @endforeach
        </div>
    </div>

    {{-- Grades by course --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200">
                    <tr>
                        <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Course</th>
                        @foreach($gradingPeriods as $period)
                        <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-500 uppercase min-w-20">{{ $period }}</th>
                        @endforeach
                        <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-500 uppercase">Avg</th>
                        <th class="text-center px-3 py-3.5 text-xs font-bold text-slate-500 uppercase">Grade</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($courseGrades as $item)
                    @php
                    $avg = $item['average'];
                    $letter = $avg !== null ? \App\Models\Grade::computeLetterGrade($avg) : '—';
                    $letterColor = $avg !== null ? ($avg>=90?'text-emerald-600':($avg>=80?'text-blue-600':($avg>=70?'text-amber-600':'text-red-600'))) : 'text-slate-400';
                    @endphp
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="px-5 py-4">
                            <p class="font-bold text-slate-900">{{ $item['course']->subject->name }}</p>
                            <p class="text-xs text-slate-500">{{ $item['course']->teacher->user->name ?? '—' }}</p>
                        </td>
                        @foreach($gradingPeriods as $period)
                        @php $g = collect($item['grades'])->firstWhere('grading_period', $period); @endphp
                        <td class="px-3 py-4 text-center font-semibold">
                            {{ $g ? number_format($g->score, 1).'%' : '—' }}
                        </td>
                        @endforeach
                        <td class="px-3 py-4 text-center font-bold text-slate-700">
                            {{ $avg !== null ? number_format($avg, 1).'%' : '—' }}
                        </td>
                        <td class="px-3 py-4 text-center text-lg font-black {{ $letterColor }}">{{ $letter }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="text-center py-12 text-slate-400">No grades recorded yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
