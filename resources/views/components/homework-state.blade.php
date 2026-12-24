@props(['state'])
@php
[$label, $colors] = match ($state) {
    'graded'    => ['Graded', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    'submitted' => ['Submitted', 'bg-blue-50 text-blue-700 border-blue-200'],
    'overdue'   => ['Overdue', 'bg-red-50 text-red-700 border-red-200'],
    'pending'   => ['Pending', 'bg-amber-50 text-amber-700 border-amber-200'],
    'past'      => ['Past', 'bg-slate-50 text-slate-600 border-slate-200'],
};
@endphp
<span class="px-2 py-0.5 rounded-full text-[10px] font-black border uppercase {{ $colors }}">{{ $label }}</span>
