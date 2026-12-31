@extends('layouts.app')
@section('title', 'Day Book')

@section('content')
@php
$campus = array_filter(['campus_id' => $campusId]);
$button = 'px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:border-primary hover:text-primary';
$field  = 'bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm';
[$previous, $next] = $month
    ? [['month' => $month->copy()->subMonth()->format('Y-m')], ['month' => $month->copy()->addMonth()->format('Y-m')]]
    : [['date' => $day->copy()->subDay()->toDateString()], ['date' => $day->copy()->addDay()->toDateString()]];
@endphp
<div class="space-y-5">
    <div class="flex items-end justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $month ? $month->format('F Y') : $day->format('l, d F Y') }}</h2>
            <p class="text-sm text-slate-500">{{ $receipts }} {{ Str::plural('receipt', $receipts) }} • Collected: <span class="font-bold text-emerald-700">@money($total)</span>@foreach($methods as $method => $amount) • {{ $method }} @money($amount)@endforeach</p>
        </div>
        <div class="flex gap-2 flex-wrap print:hidden">
            <a href="{{ route('admin.fees.day-book', $previous + $campus) }}" class="{{ $button }}">Previous</a>
            <a href="{{ route('admin.fees.day-book', $next + $campus) }}" class="{{ $button }}">Next</a>
            <form method="GET" class="flex gap-2 flex-wrap">
                @if($campuses->count() > 1)
                <select name="campus_id" aria-label="Campus" onchange="this.form.submit()" class="{{ $field }} pr-9">
                    <option value="">Whole school</option>
                    @foreach($campuses as $option)<option value="{{ $option->id }}" @selected($campusId === $option->id)>{{ $option->name }}</option>@endforeach
                </select>
                @endif
                @if($month)
                <input type="month" name="month" aria-label="Month" value="{{ $month->format('Y-m') }}" class="{{ $field }}">
                @else
                <input type="date" name="date" aria-label="Day" value="{{ $day->toDateString() }}" class="{{ $field }}">
                @endif
                <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Show</button>
            </form>
            @if($month)
            <a href="{{ route('admin.fees.day-book', $campus) }}" class="{{ $button }}">Today</a>
            @else
            <a href="{{ route('admin.fees.day-book', ['month' => $day->format('Y-m')] + $campus) }}" class="{{ $button }}">Whole Month</a>
            @endif
            <button type="button" onclick="window.print()" class="{{ $button }}">Print</button>
            <a href="{{ route('admin.fees.day-book.download', ($month ? ['month' => $month->format('Y-m')] : ['date' => $day->toDateString()]) + $campus) }}" class="{{ $button }}">Download Excel</a>
        </div>
    </div>

    @if($table->rows)
    @include('fees._figures')
    <p class="text-xs text-slate-500">Money is counted on the day it was received. A part payment fills the fees of its bill in order, and fines last.</p>
    @else
    <p class="bg-white rounded-xl border border-slate-200 p-12 text-center text-slate-500">No fees were received {{ $month ? 'in this month' : 'on this day' }}.</p>
    @endif
</div>
@endsection
