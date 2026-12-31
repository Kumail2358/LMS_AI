@extends('layouts.app')
@section('title', 'Class Summary')

@section('content')
@php $button = 'px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:border-primary hover:text-primary'; @endphp
<div class="space-y-5">
    <div class="flex items-end justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">Class Summary</h2>
            <p class="text-sm text-slate-500">Active students on {{ today()->format('d M Y') }}. New means admitted since {{ $starts->format('F Y') }}.</p>
        </div>
        <div class="flex gap-2 flex-wrap print:hidden">
            @if($campuses->count() > 1)
            <form method="GET">
                <select name="campus_id" aria-label="Campus" onchange="this.form.submit()" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 pr-9 text-sm">
                    <option value="">Whole school</option>
                    @foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected($campusId === $campus->id)>{{ $campus->name }}</option>@endforeach
                </select>
                <noscript><button type="submit">Show</button></noscript>
            </form>
            @endif
            <button type="button" onclick="window.print()" class="{{ $button }}">Print</button>
            <a href="{{ route('admin.fees.class-summary.download', array_filter(['campus_id' => $campusId])) }}" class="{{ $button }}">Download Excel</a>
        </div>
    </div>

    @if($table->rows)
    @include('fees._figures')
    <p class="text-xs text-slate-500">Fee for a month is what the class's monthly fees come to today, after every discount. Click a class to open its fee sheet.</p>
    @else
    <p class="bg-white rounded-xl border border-slate-200 p-12 text-center text-slate-500">There are no active students yet.</p>
    @endif
</div>
@endsection
