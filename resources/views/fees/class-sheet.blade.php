@extends('layouts.app')
@section('title', 'Class Fee Sheet')

@section('content')
@php
// Whole rupees need no decimals, and a narrow column has no room for the currency.
$figure  = fn ($value) => number_format($value, floor($value) == $value ? 0 : 2);
$query   = array_filter(['class' => $key, 'year' => $year?->id]);
$collect = auth()->user()->can('fees.manage');
@endphp
<div class="space-y-5">
    <div class="flex items-end justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $title ?: 'Class Fee Sheet' }}</h2>
            <p class="text-sm text-slate-500">{{ $months->first()->format('F Y') }} to {{ $months->last()->format('F Y') }}@if($class) • {{ $rows->count() }} {{ Str::plural('student', $rows->count()) }} • Owed: <span class="font-bold text-red-600">@money($due)</span>@endif</p>
        </div>
        <form method="GET" class="flex gap-2 flex-wrap">
            <select name="class" aria-label="Class" onchange="this.form.submit()" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
                <optgroup label="Whole class">
                    @foreach($grades as $value => $name)<option value="{{ $value }}" @selected($value === $key)>{{ $name }}</option>@endforeach
                </optgroup>
                @if($sections->isNotEmpty())
                <optgroup label="Section">
                    @foreach($sections as $value => $name)<option value="{{ $value }}" @selected($value === $key)>{{ $name }}</option>@endforeach
                </optgroup>
                @endif
            </select>
            @if($years->count() > 1)
            <select name="year" aria-label="School year" onchange="this.form.submit()" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
                @foreach($years as $option)<option value="{{ $option->id }}" @selected($option->is($year))>{{ $option->name }}</option>@endforeach
            </select>
            @endif
            <noscript><button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold">Show</button></noscript>
            @if($class)
            <a href="{{ route('admin.fees.sheet.print', $query) }}" target="_blank" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Print</a>
            <a href="{{ route('admin.fees.sheet.download', $query) }}" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Download Excel</a>
            @endif
        </form>
    </div>

    @if($rows->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-12 text-center text-slate-500">{{ $class ? 'No students in this class.' : 'No student has a class yet.' }}</p>
    @else
    <p class="text-sm text-slate-500">Paid months show the amount and receipt number.{{ $collect ? ' Click a red amount to take the payment.' : ' Red amounts are unpaid.' }} A dash means no challan was made.</p>
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-auto max-h-[75vh]">
        <table class="w-full text-xs text-right whitespace-nowrap">
            <thead class="sticky top-0 z-20 bg-slate-50 font-bold text-slate-500">
                <tr class="border-b border-slate-200">
                    <th scope="col" class="sticky left-0 z-10 bg-slate-50 text-left px-3 py-3">Student</th>
                    @foreach($months as $month)<th scope="col" class="px-1.5 py-3">{{ $month->format('M') }}<span class="block font-normal">{{ $month->format('Y') }}</span></th>@endforeach
                    <th scope="col" class="px-1.5 py-3">Months<span class="block font-normal">owed</span></th>
                    @if($earlier > 0)<th scope="col" class="px-1.5 py-3">Owed from<span class="block font-normal">earlier</span></th>@endif
                    <th scope="col" class="px-3 py-3">Total<span class="block font-normal">owed</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($rows as $row)
                <tr class="group hover:bg-slate-50">
                    <th scope="row" class="sticky left-0 z-10 bg-white group-hover:bg-slate-50 text-left px-3 py-2 font-normal">
                        <a href="{{ route('fees.student', $row['student']) }}" class="font-bold text-sm text-slate-900 hover:text-primary">{{ $row['student']->user->name }}</a>
                        @if($row['student']->tuition_discount_label)<span class="ml-1 px-1.5 py-0.5 rounded bg-primary/10 text-primary text-[10px] font-bold">{{ $row['student']->tuition_discount_label }}</span>@endif
                        <span class="block text-slate-500">{{ $row['student']->student_id }}{{ $row['parent'] ? " • {$row['parent']}" : '' }}{{ $row['student']->status === 'active' ? '' : ' • ' . ucfirst($row['student']->status) }}</span>
                    </th>
                    @foreach($row['cells'] as $month => $cell)
                    <td class="px-1.5 py-2 align-top">
                        @if(!$cell)
                        <span class="text-slate-300">–</span>
                        @else
                        @if($cell['paid'] > 0 || $cell['due'] <= 0)<span class="block font-bold text-emerald-700">{{ $figure($cell['paid']) }}</span>@endif
                        @if($cell['due'] > 0)
                        @if($collect)<a href="{{ route('admin.fee-checkout', ['student' => $row['student']->id, 'month' => $month]) }}" class="block font-bold text-red-600 hover:underline" aria-label="Take {{ $figure($cell['due']) }} from {{ $row['student']->user->name }} for {{ $month }}">{{ $figure($cell['due']) }}</a>
                        @else<span class="block font-bold text-red-600">{{ $figure($cell['due']) }}</span>@endif
                        @endif
                        @foreach($cell['receipts'] as $id => $number)<a href="{{ route('fees.receipt', $id) }}" target="_blank" class="block text-[10px] text-slate-500 hover:text-primary hover:underline">{{ $number }}</a>@endforeach
                        @endif
                    </td>
                    @endforeach
                    <td class="px-1.5 py-2 align-top font-bold">{{ $row['months'] ?: '' }}</td>
                    @if($earlier > 0)<td class="px-1.5 py-2 align-top">{{ $row['earlier'] > 0 ? $figure($row['earlier']) : '' }}</td>@endif
                    <td class="px-3 py-2 align-top font-black {{ $row['due'] > 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ $figure($row['due']) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot class="sticky bottom-0 z-20 bg-slate-50 font-bold">
                @foreach(['paid' => 'Received', 'due' => 'Still owed'] as $part => $label)
                <tr class="{{ $part === 'paid' ? 'border-t border-slate-200 text-emerald-700' : 'text-red-600' }}">
                    <th scope="row" class="sticky left-0 z-10 bg-slate-50 text-left px-3 py-2">{{ $label }}</th>
                    @foreach($totals as $total)<td class="px-1.5 py-2">{{ $figure($total[$part]) }}</td>@endforeach
                    <td></td>
                    @if($earlier > 0)<td class="px-1.5 py-2">{{ $part === 'due' ? $figure($earlier) : '' }}</td>@endif
                    <td class="px-3 py-2">{{ $part === 'due' ? $figure($due) : $figure($totals->sum('paid')) }}</td>
                </tr>
                @endforeach
            </tfoot>
        </table>
    </div>
    @endif
</div>
@endsection
