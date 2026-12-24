{{-- A student's class register for the current year: totals, then the days they were not simply present. --}}
@props(['student'])
@php
$records = $student->dailyAttendance()
    ->whereHas('classSection.academicYear', fn ($q) => $q->where('is_current', true))
    ->orderByDesc('date')->get();
$counts  = $records->countBy('status');
$notable = $records->where('status', '!=', 'present')->take(10);
@endphp
<div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
    <h3 class="font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4">Daily Attendance This Year</h3>
    @if($records->isEmpty())
    <p class="text-sm text-slate-400 text-center py-3">No days marked yet.</p>
    @else
    <p class="text-sm text-slate-700">
        <strong class="text-2xl font-black text-primary">{{ \App\Models\DailyAttendance::rate($records->pluck('status')) }}%</strong>
        over {{ $records->count() }} day(s):
        @foreach(\App\Models\DailyAttendance::STATUSES as $status => $label){{ $counts[$status] ?? 0 }} {{ strtolower($label) }}{{ $loop->last ? '.' : ', ' }}@endforeach
    </p>
    @foreach($notable as $record)
    <div class="flex justify-between gap-4 py-1.5 text-sm border-t border-slate-50 {{ $loop->first ? 'mt-3' : '' }}">
        <span class="text-slate-700">{{ $record->date->format('D, d M Y') }}@if($record->remarks)<span class="text-slate-500">: {{ $record->remarks }}</span>@endif</span>
        <span class="font-bold {{ $record->status === 'absent' ? 'text-red-600' : 'text-slate-900' }}">{{ $record->status_label }}</span>
    </div>
    @endforeach
    @endif
</div>
