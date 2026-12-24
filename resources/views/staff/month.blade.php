@extends('layouts.app')
@section('title', 'Monthly Staff Attendance')

@section('content')
@php
    $letters = ['present' => ['P', 'text-emerald-700'], 'late' => ['L', 'text-amber-700'], 'half_day' => ['H', 'text-violet-700'], 'absent' => ['A', 'text-red-600 font-black'], 'leave' => ['V', 'text-blue-700']];
@endphp
<div class="space-y-6">
    <div class="flex items-center gap-4 flex-wrap">
        <a href="{{ route('admin.staff-attendance') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to the day">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div class="flex-1">
            <h2 class="text-xl font-black text-slate-900">Staff Attendance, {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-slate-500">P present, L late, H half day, A absent, V on leave. Grey days are closed. Empty days are not marked.</p>
        </div>
        <form method="GET" class="flex gap-2">
            <input type="month" name="month" aria-label="Month" value="{{ $month->format('Y-m') }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Show</button>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-xs text-center">
            <thead class="bg-slate-50 border-b border-slate-200 font-bold text-slate-500">
                <tr>
                    <th class="text-left px-4 py-3">Name</th>
                    @foreach($letters as [$letter, $class])<th class="px-2 py-3 bg-white border-x border-slate-200 {{ $class }}">{{ $letter }}</th>@endforeach
                    @for($day = 1; $day <= $month->daysInMonth; $day++)
                    <th class="px-1.5 py-3 {{ isset($working[$month->copy()->day($day)->toDateString()]) ? '' : 'bg-slate-200 text-slate-400' }}" title="{{ $month->copy()->day($day)->format('l, d M') }}">{{ $day }}</th>
                    @endfor
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($staff as $person)
                @php $row = $days[$person->id]; $counts = $row->pluck('status')->filter()->countBy(); @endphp
                <tr>
                    <td class="text-left px-4 py-2.5 text-sm font-bold text-slate-900 whitespace-nowrap">{{ $person->name }}</td>
                    @foreach(array_keys($letters) as $status)<td class="px-2 py-2.5 font-bold border-x border-slate-100">{{ $counts[$status] ?? 0 }}</td>@endforeach
                    @for($day = 1; $day <= $month->daysInMonth; $day++)
                    @php $date = $month->copy()->day($day)->toDateString(); [$letter, $class] = $letters[$row[$date]['status'] ?? ''] ?? ['', '']; @endphp
                    <td class="px-1.5 py-2.5 {{ $class }} {{ isset($working[$date]) ? '' : 'bg-slate-100' }}">{{ $letter }}</td>
                    @endfor
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
