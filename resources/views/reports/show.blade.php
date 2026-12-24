@extends('layouts.app')
@section('title', 'School Report')

@section('content')
@php
    $attendance = $figures['attendance'];
    $money      = $figures['money'] ?? null;
    $change     = fn (?float $points) => match (true) {
        $points === null => 'No register for the month before',
        $points == 0     => 'Same as the month before',
        default          => abs($points) . ' points ' . ($points > 0 ? 'higher' : 'lower') . ' than the month before',
    };
@endphp
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">School Report, {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-slate-500">{{ $campusId ? $campuses->firstWhere('id', $campusId)?->name : 'Whole school' }}{{ $figures['month_is_over'] ? '' : ', figures so far' }}</p>
        </div>
        <form method="GET" class="flex gap-2 flex-wrap print:hidden">
            @if($campuses->count() > 1)
            <select name="campus_id" aria-label="Campus" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 pr-9 text-sm">
                <option value="">Whole school</option>
                @foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected($campusId === $campus->id)>{{ $campus->name }}</option>@endforeach
            </select>
            @endif
            <input type="month" name="month" aria-label="Month" value="{{ $month->format('Y-m') }}" max="{{ today()->format('Y-m') }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Show</button>
            <button type="button" onclick="window.print()" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Print</button>
        </form>
    </div>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex items-start justify-between gap-3 flex-wrap">
            <div>
                <h3 class="font-bold text-slate-900">Summary</h3>
                @if($written)
                <p class="text-xs text-slate-500">Written by AI on {{ $written->updated_at->format('d M Y, H:i') }}. AI can make mistakes, so check it against the figures below.</p>
                @endif
            </div>
            @if($assistant->isConnected())
            <form method="POST" action="{{ route('admin.reports.write') }}" class="print:hidden" onsubmit="const button = this.querySelector('button'); button.disabled = true; button.textContent = 'Writing, up to a minute';">
                @csrf
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <input type="hidden" name="campus_id" value="{{ request('campus_id') }}">
                <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 disabled:opacity-60">{{ $written ? 'Write again' : 'Write with AI' }}</button>
            </form>
            @endif
        </div>

        @if($written)
            @if($written->figures != $figures)
            <p class="text-sm bg-amber-50 text-amber-800 border border-amber-200 rounded-xl px-4 py-3">The figures have changed since this was written.</p>
            @endif
            <p class="text-sm text-slate-700 leading-relaxed">{{ $written->content['summary'] }}</p>
            <div class="grid md:grid-cols-3 gap-6">
                @foreach(['good' => 'Going well', 'attention' => 'Needs attention', 'actions' => 'What to do next'] as $part => $title)
                @if($written->content[$part])
                <div>
                    <h4 class="text-sm font-bold text-slate-900 mb-2">{{ $title }}</h4>
                    <ul class="list-disc pl-5 space-y-1.5 text-sm text-slate-700">
                        @foreach($written->content[$part] as $point)<li>{{ $point }}</li>@endforeach
                    </ul>
                </div>
                @endif
                @endforeach
            </div>
        @elseif($assistant->isConnected())
            <p class="text-sm text-slate-500">AI can put this month into words: what went well, what needs attention and what to do next.</p>
        @else
            <p class="text-sm text-slate-500">AI summaries are not switched on for this site yet. The figures below work without them.</p>
        @endif
        @if($assistant->isConnected())
        <p class="text-xs text-slate-500 print:hidden">Only the figures on this page are sent to {{ $assistant->providerName() }}. No names of students, parents or staff are sent.</p>
        @endif
    </section>

    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach(array_filter([
            ['Students', number_format($figures['active_students']), 'Active today'],
            ['Attendance', $attendance['percent'] === null ? 'Not marked' : $attendance['percent'] . '%', $attendance['percent'] === null ? '' : $change($attendance['change'])],
            $money ? ['Fees received', auth()->user()->institution->formatMoney($money['fees_received']), auth()->user()->institution->formatMoney($money['fees_received_month_before']) . ' the month before'] : null,
            $money ? ['Overdue today', auth()->user()->institution->formatMoney($money['overdue_today']), $money['students_overdue_today'] . ' ' . Str::plural('student', $money['students_overdue_today'])] : null,
        ]) as [$label, $value, $note])
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <p class="text-xs text-slate-500 font-medium">{{ $label }}</p>
            <p class="text-2xl font-black text-slate-900">{{ $value }}</p>
            <p class="text-xs text-slate-500 mt-1">{{ $note }}</p>
        </div>
        @endforeach
    </div>
    @if($money)
    <p class="text-sm text-slate-600">Spent: @money($money['spent']), against @money($money['spent_month_before']) the month before. Left over: @money($money['left_over']).</p>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <h3 class="font-bold text-slate-900 px-5 py-4">Attendance by Class</h3>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-y border-slate-200 text-xs font-bold text-slate-500 uppercase">
                <tr><th class="px-5 py-3 text-left">Class</th><th class="px-5 py-3 text-right">Attendance</th><th class="px-5 py-3 text-left">Change</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($attendance['classes'] as $row)
                <tr><td class="px-5 py-2.5">{{ $row['class'] }}</td><td class="px-5 py-2.5 text-right font-bold">{{ $row['percent'] }}%</td><td class="px-5 py-2.5 text-slate-500">{{ $change($row['change']) }}</td></tr>
                @empty
                <tr><td colspan="3" class="px-5 py-6 text-center text-slate-400">No class register was marked this month.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @forelse($figures['exam_results'] as $exam)
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <h3 class="font-bold text-slate-900 px-5 py-4">Results of {{ $exam['exam'] }}</h3>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-y border-slate-200 text-xs font-bold text-slate-500 uppercase">
                <tr><th class="px-5 py-3 text-left">Class</th><th class="px-5 py-3 text-left">Subject</th><th class="px-5 py-3 text-right">Average</th><th class="px-5 py-3 text-right">Passed</th><th class="px-5 py-3 text-right">Students</th><th class="px-5 py-3 text-right">Absent</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($exam['papers'] as $row)
                <tr>
                    <td class="px-5 py-2.5">{{ $row['class'] }}</td><td class="px-5 py-2.5">{{ $row['subject'] }}</td>
                    <td class="px-5 py-2.5 text-right font-bold">{{ $row['average_percent'] === null ? '-' : $row['average_percent'] . '%' }}</td>
                    <td class="px-5 py-2.5 text-right">{{ $row['passed_percent'] === null ? '-' : $row['passed_percent'] . '%' }}</td>
                    <td class="px-5 py-2.5 text-right">{{ $row['students'] }}</td><td class="px-5 py-2.5 text-right">{{ $row['absent'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @empty
    <p class="text-sm text-slate-500">No exam results were published this month.</p>
    @endforelse
</div>
@endsection
