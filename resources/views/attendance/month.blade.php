@extends('layouts.app')
@section('title', 'Monthly Attendance')

@section('content')
@php $letters = ['present' => ['P', 'text-emerald-700'], 'absent' => ['A', 'text-red-600 font-black'], 'late' => ['L', 'text-amber-700'], 'excused' => ['V', 'text-blue-700']]; @endphp
<div class="space-y-6">
    <div class="flex items-center gap-4 flex-wrap">
        <a href="{{ route('attendance') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to classes">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div class="flex-1">
            <h2 class="text-xl font-black text-slate-900">{{ $section->gradeLevel?->name }} {{ $section->name }}, {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-slate-500">P present, A absent, L late, V on leave</p>
        </div>
        <form method="GET" class="flex gap-2">
            <input type="month" name="month" aria-label="Month" value="{{ $month->format('Y-m') }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Show</button>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        @if($days->isEmpty())
        <p class="text-center py-10 text-sm text-slate-400">No register was marked this month.</p>
        @else
        <table class="w-full text-xs text-center">
            <thead class="bg-slate-50 border-b border-slate-200 font-bold text-slate-500">
                <tr>
                    <th class="text-left px-4 py-3">Student</th>
                    @foreach($days as $day)<th class="px-1.5 py-3" title="{{ $day->format('l, d M') }}">{{ $day->day }}</th>@endforeach
                    <th class="px-3 py-3">Absent</th>
                    <th class="px-3 py-3">Rate</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($students as $student)
                @php $row = $marks[$student->id] ?? collect(); $rate = \App\Models\DailyAttendance::rate($row); @endphp
                <tr>
                    <td class="text-left px-4 py-2.5 text-sm font-bold text-slate-900 whitespace-nowrap">{{ $student->user->name }}</td>
                    @foreach($days as $day)
                    @php [$letter, $class] = $letters[$row[$day->toDateString()] ?? ''] ?? ['', '']; @endphp
                    <td class="px-1.5 py-2.5 {{ $class }}">{{ $letter }}</td>
                    @endforeach
                    <td class="px-3 py-2.5 font-bold">{{ $row->filter(fn ($status) => $status === 'absent')->count() }}</td>
                    <td class="px-3 py-2.5 font-bold">{{ $rate === null ? '' : "{$rate}%" }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
@endsection
