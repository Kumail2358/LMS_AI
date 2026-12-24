@extends('layouts.app')
@section('title', 'Timetable')

@section('content')
@php
$cells   = $lessons->groupBy(fn ($lesson) => "{$lesson->day}.{$lesson->period->starts_at}.{$lesson->period->ends_at}");
$times   = $lessons->pluck('period')->unique(fn ($period) => $period->starts_at . $period->ends_at)->sortBy('starts_at');
$days    = auth()->user()->institution->schoolDays();
@endphp
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <h2 class="text-xl font-black text-slate-900">{{ $title }}{{ in_array($title, ['My Timetable']) ? '' : ': Timetable' }}</h2>
        <button type="button" onclick="window.print()" class="px-5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary print:hidden">Print</button>
    </div>

    @if(($children ?? collect())->count() > 1)
    <div class="flex gap-2 flex-wrap print:hidden">
        @foreach($children as $child)
        <a href="{{ route('timetable', ['student' => $child->id]) }}" class="px-4 py-2 rounded-xl text-sm font-bold {{ $child->is($student) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $child->user->name }}</a>
        @endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        @if($lessons->isEmpty())
        <p class="text-center py-10 text-sm text-slate-400">No lessons on the timetable yet.</p>
        @else
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr><th class="px-4 py-3">Time</th>@foreach($days as $name)<th class="px-4 py-3">{{ $name }}</th>@endforeach</tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($times as $time)
                <tr class="align-top">
                    <td class="px-4 py-3 whitespace-nowrap"><strong class="text-slate-900">{{ $time->starts_at }}</strong><span class="block text-xs text-slate-500">to {{ $time->ends_at }}</span></td>
                    @foreach($days as $day => $name)
                    <td class="px-4 py-3 min-w-28">
                        @foreach($cells["{$day}.{$time->starts_at}.{$time->ends_at}"] ?? [] as $lesson)
                        <p class="font-bold text-slate-900">{{ $lesson->course->subject->name }}</p>
                        <p class="text-xs text-slate-500">{{ $by === 'teacher' ? $lesson->course->classSection->gradeLevel?->name . ' ' . $lesson->course->classSection->name : $lesson->course->teacher->name }}{{ $lesson->place ? ", room {$lesson->place}" : '' }}</p>
                        @endforeach
                    </td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
@endsection
