@extends('layouts.app')
@section('title', 'July to June Summary')

@section('content')
@php $button = 'px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:border-primary hover:text-primary'; @endphp
<div class="space-y-5">
    <div class="flex items-end justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">July {{ $year }} to June {{ $year + 1 }}</h2>
            <p class="text-sm text-slate-500">{{ $campusId ? $campuses->firstWhere('id', $campusId)?->name . ' • ' : '' }}Income @money($in) • Spent @money($out) • Left over <span class="font-bold {{ $in < $out ? 'text-red-600' : 'text-emerald-700' }}">@money($in - $out)</span></p>
        </div>
        <div class="flex gap-2 flex-wrap print:hidden">
            <form method="GET" class="flex gap-2 flex-wrap">
                @if($campuses->count() > 1)
                <select name="campus_id" aria-label="Campus" onchange="this.form.submit()" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 pr-9 text-sm">
                    <option value="">Whole school</option>
                    @foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected($campusId === $campus->id)>{{ $campus->name }}</option>@endforeach
                </select>
                @endif
                <select name="year" aria-label="Year" onchange="this.form.submit()" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 pr-9 text-sm">
                    @foreach(range($current, min($year, $current - 4)) as $option)<option value="{{ $option }}" @selected($option === $year)>July {{ $option }} to June {{ $option + 1 }}</option>@endforeach
                </select>
                <noscript><button type="submit">Show</button></noscript>
            </form>
            <button type="button" onclick="window.print()" class="{{ $button }}">Print</button>
            <a href="{{ route('admin.finance.year.download', array_filter(['year' => $year, 'campus_id' => $campusId])) }}" class="{{ $button }}">Download Excel</a>
        </div>
    </div>

    @include('fees._figures')
    <p class="text-xs text-slate-500">The running balance starts from zero in July. Spent includes salaries paid from payroll. Click a month to see its days.</p>
</div>
@endsection
