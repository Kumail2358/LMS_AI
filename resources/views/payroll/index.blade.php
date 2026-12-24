@extends('layouts.app')
@section('title', 'Payroll')

@section('content')
@php
    $colors = ['draft' => 'text-amber-700', 'final' => 'text-blue-700', 'paid' => 'text-emerald-700'];
    $key    = $month->format('Y-m');
@endphp
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Payroll, {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-slate-500">{{ $slips->isEmpty() ? 'Not prepared yet' : $counts->map(fn ($count, $status) => $count . ' ' . strtolower(\App\Models\Payslip::STATUSES[$status]))->implode(', ') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <form method="GET" class="flex gap-2">
                <input type="month" name="month" aria-label="Month" value="{{ $key }}" max="{{ today()->format('Y-m') }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
                <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Open</button>
            </form>
            <a href="{{ route('admin.salaries') }}" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Salaries</a>
        </div>
    </div>

    @if($noSalary)
    <p class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-5 py-3 text-sm">{{ $noSalary }} active staff have no salary set, so they are not on the payroll. <a href="{{ route('admin.salaries') }}" class="font-bold underline">Set salaries</a></p>
    @endif
    @if($unmarked->isNotEmpty())
    <p class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-5 py-3 text-sm">Some school days are not marked in the staff register, or are still to come. They are paid as normal days. Mark them and prepare the month again if anyone was away: {{ $unmarked->map(fn ($slip) => "{$slip->user->name} ({$slip->days['unmarked']})")->implode(', ') }}.</p>
    @endif

    <div class="flex gap-3 flex-wrap">
        <form method="POST" action="{{ route('admin.payroll.prepare') }}">
            @csrf <input type="hidden" name="month" value="{{ $key }}">
            <button type="submit" class="px-6 py-3 {{ $slips->isEmpty() ? 'bg-primary text-white' : 'border border-primary text-primary' }} rounded-xl font-bold text-sm hover:opacity-90">{{ $slips->isEmpty() ? 'Prepare Month' : 'Prepare Again' }}</button>
        </form>
        @if($counts['draft'] ?? 0)
        <form method="POST" action="{{ route('admin.payroll.finalise') }}">
            @csrf <input type="hidden" name="month" value="{{ $key }}">
            <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Make {{ $counts['draft'] }} Final</button>
        </form>
        @endif
        @if($slips->isNotEmpty())
        <a href="{{ route('admin.payroll.download', ['month' => $key]) }}" class="px-6 py-3 border border-slate-200 bg-white text-slate-700 rounded-xl font-bold text-sm hover:bg-slate-50">Download Excel</a>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.payroll.pay') }}" class="space-y-4">
        @csrf <input type="hidden" name="month" value="{{ $key }}">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                    <tr><th class="px-5 py-3">Name</th><th class="px-3 py-3 text-right">Absent</th><th class="px-3 py-3 text-right">Unpaid leave</th><th class="px-3 py-3 text-right">Late</th><th class="px-3 py-3 text-right">Earnings</th><th class="px-3 py-3 text-right">Deductions</th><th class="px-3 py-3 text-right">Net pay</th><th class="px-3 py-3">Status</th><th class="px-5 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($slips as $slip)
                    <tr>
                        <td class="px-5 py-3">
                            <label class="flex items-center gap-3">
                                @if($slip->status === 'final')<input type="checkbox" name="slips[]" value="{{ $slip->id }}" checked class="rounded border-slate-300 text-primary focus:ring-primary">@endif
                                <span class="font-bold text-slate-900">{{ $slip->user->name }}<span class="block text-xs font-normal text-slate-500">{{ $slip->user->role?->name }}</span></span>
                            </label>
                        </td>
                        <td class="px-3 py-3 text-right">{{ $slip->days['absence'] ?: '' }}</td>
                        <td class="px-3 py-3 text-right">{{ $slip->days['unpaid_leave'] ?: '' }}</td>
                        <td class="px-3 py-3 text-right">{{ $slip->days['late'] ?: '' }}</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap">@money($slip->earnings)</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap">@money($slip->deductions)</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap font-bold {{ $slip->net < 0 ? 'text-red-600' : 'text-slate-900' }}">@money($slip->net)</td>
                        <td class="px-3 py-3 font-bold {{ $colors[$slip->status] }}">{{ \App\Models\Payslip::STATUSES[$slip->status] }}@if($slip->paid_on)<span class="block text-xs font-normal text-slate-500 whitespace-nowrap">{{ $slip->paid_on->format('d M Y') }}</span>@endif</td>
                        <td class="px-5 py-3 text-right"><a href="{{ route('admin.payroll.show', $slip) }}" class="text-xs text-primary font-bold hover:underline">Open</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="text-center py-10 text-slate-400">Prepare the month to work out everyone's pay from salaries, attendance and leave.</td></tr>
                    @endforelse
                </tbody>
                @if($slips->isNotEmpty())
                <tfoot class="border-t border-slate-200 bg-slate-50 font-bold text-slate-900">
                    <tr><td class="px-5 py-3" colspan="4">Total</td><td class="px-3 py-3 text-right whitespace-nowrap">@money($slips->sum('earnings'))</td><td class="px-3 py-3 text-right whitespace-nowrap">@money($slips->sum('deductions'))</td><td class="px-3 py-3 text-right whitespace-nowrap">@money($slips->sum('net'))</td><td colspan="2"></td></tr>
                </tfoot>
                @endif
            </table>
        </div>
        @if($counts['final'] ?? 0)
        <div class="flex items-end gap-3 flex-wrap">
            <x-field name="paid_on" label="Paid on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
            <button type="submit" class="px-6 py-3 bg-emerald-600 text-white rounded-xl font-bold text-sm hover:opacity-90">Mark Ticked as Paid</button>
            <p class="text-xs text-slate-500 pb-3">This only records the payment. Send the money through your bank or in cash.</p>
        </div>
        @endif
    </form>
</div>
@endsection
