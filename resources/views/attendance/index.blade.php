@extends('layouts.app')
@section('title', 'Class Attendance')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Class Attendance</h2>
            <p class="text-sm text-slate-500">{{ $date->format('l, d M Y') }}</p>
        </div>
        <form method="GET" class="flex gap-2">
            <input type="date" name="date" aria-label="Date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Show</button>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr>
                    <th class="px-5 py-3.5">Class</th>
                    <th class="px-5 py-3.5">Class Teacher</th>
                    <th class="px-5 py-3.5 text-right">Students</th>
                    @foreach(\App\Models\DailyAttendance::STATUSES as $label)<th class="px-5 py-3.5 text-right">{{ $label }}</th>@endforeach
                    <th class="px-5 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($sections as $section)
                @php $count = $counts[$section->id] ?? null; @endphp
                <tr>
                    <td class="px-5 py-4 font-bold text-slate-900">{{ $section->gradeLevel?->name }} {{ $section->name }}<p class="text-xs font-normal text-slate-500">{{ $section->campus?->name }}</p></td>
                    <td class="px-5 py-4 text-slate-600">{{ $section->classTeacher?->user->name ?? 'None' }}</td>
                    <td class="px-5 py-4 text-right">{{ $section->students_count }}</td>
                    @if($count)
                    @foreach(array_keys(\App\Models\DailyAttendance::STATUSES) as $status)<td class="px-5 py-4 text-right font-bold {{ $status === 'absent' && isset($count[$status]) ? 'text-red-600' : '' }}">{{ $count[$status] ?? 0 }}</td>@endforeach
                    @else
                    <td colspan="4" class="px-5 py-4 text-right text-amber-700 font-bold">Not marked</td>
                    @endif
                    <td class="px-5 py-4 text-right whitespace-nowrap">
                        <a href="{{ route('attendance.register', ['section' => $section, 'date' => $date->toDateString()]) }}" class="text-xs text-primary font-bold hover:underline">{{ $count ? 'Edit' : 'Mark' }}</a>
                        <a href="{{ route('attendance.month', ['section' => $section, 'month' => $date->format('Y-m')]) }}" class="ml-3 text-xs text-primary font-bold hover:underline">Month</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center py-10 text-slate-400">{{ auth()->user()->can('attendance.manage') ? 'No class sections in the current year.' : 'You are not the class teacher of any section.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
