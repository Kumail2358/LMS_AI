@extends('layouts.app')
@section('title', 'Income and Expenses')

@section('content')
@php $balance = $report['totalIn'] - $report['totalOut']; @endphp
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Income and Expenses, {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-slate-500">{{ $campusId ? $campuses->firstWhere('id', $campusId)?->name : 'Whole school' }}. Counted on the day the money was received or paid.</p>
        </div>
        <form method="GET" class="flex gap-2 flex-wrap print:hidden">
            @if($campuses->count() > 1)
            <select name="campus_id" aria-label="Campus" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 pr-9 text-sm">
                <option value="">Whole school</option>
                @foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected($campusId === $campus->id)>{{ $campus->name }}</option>@endforeach
            </select>
            @endif
            <input type="month" name="month" aria-label="Month" value="{{ $month->format('Y-m') }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Show</button>
            <a href="{{ route('admin.finance.year', array_filter(['campus_id' => request('campus_id')])) }}" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">July to June Summary</a>
            <button type="button" onclick="window.print()" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Print</button>
        </form>
    </div>

    <div class="grid sm:grid-cols-3 gap-4">
        @foreach([['Money in', $report['totalIn'], 'text-emerald-700'], ['Money out', $report['totalOut'], 'text-red-600'], ['Left over', $balance, $balance < 0 ? 'text-red-600' : 'text-slate-900']] as [$label, $amount, $color])
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <p class="text-xs text-slate-500 font-medium">{{ $label }}</p>
            <p class="text-2xl font-black {{ $color }}">@money($amount)</p>
        </div>
        @endforeach
    </div>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        @foreach([['Fees received', $report['income'], $report['totalIn'], 'No fees were received this month.'],
            ['Spent', collect($report['salaries'] ? ['Salaries paid' => $report['salaries']] : [])->union($report['expenses']), $report['totalOut'], 'Nothing was spent this month.']] as [$title, $rows, $total, $empty])
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-3">{{ $title }}</h3>
            @forelse($rows as $name => $amount)
            <p class="flex justify-between gap-4 py-2 text-sm border-b border-slate-100"><span>{{ $name }}</span><span class="whitespace-nowrap">@money($amount)</span></p>
            @empty
            <p class="text-sm text-slate-400 py-2">{{ $empty }}</p>
            @endforelse
            <p class="flex justify-between gap-4 pt-3 text-sm font-black text-slate-900"><span>Total</span><span class="whitespace-nowrap">@money($total)</span></p>
        </div>
        @endforeach
    </div>
    @if($campusId && !auth()->user()->campus_id)
    <p class="text-xs text-slate-500">Salaries of staff who work at every campus are only in the whole school report.</p>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <h3 class="font-bold text-slate-900 px-5 py-4">Last 12 Months</h3>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-y border-slate-200 text-xs font-bold text-slate-500 uppercase">
                <tr><th class="px-5 py-3 text-left">Month</th><th class="px-5 py-3 text-right">In</th><th class="px-5 py-3 text-right">Out</th><th class="px-5 py-3 text-right">Left over</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach(array_reverse($year) as $row)
                <tr>
                    <td class="px-5 py-2.5"><a href="{{ route('admin.finance', array_filter(['month' => $row['month']->format('Y-m'), 'campus_id' => request('campus_id')])) }}" class="text-primary font-bold hover:underline">{{ $row['month']->format('F Y') }}</a></td>
                    <td class="px-5 py-2.5 text-right whitespace-nowrap">@money($row['in'])</td>
                    <td class="px-5 py-2.5 text-right whitespace-nowrap">@money($row['out'])</td>
                    <td class="px-5 py-2.5 text-right whitespace-nowrap font-bold {{ $row['in'] < $row['out'] ? 'text-red-600' : 'text-slate-900' }}">@money($row['in'] - $row['out'])</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
