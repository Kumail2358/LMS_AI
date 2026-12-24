@extends('layouts.app')
@section('title', 'Payslip')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <a href="{{ route('admin.payroll', ['month' => $slip->month->format('Y-m')]) }}" class="text-xs text-primary font-bold hover:underline">Back to {{ $slip->month->format('F Y') }}</a>
            <h2 class="text-xl font-black text-slate-900 mt-1">{{ $slip->user->name }}</h2>
            <p class="text-sm text-slate-500">{{ $slip->month->format('F Y') }}, {{ strtolower(\App\Models\Payslip::STATUSES[$slip->status]) }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('payslips.show', $slip) }}" target="_blank" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Print</a>
            @if($slip->status !== 'draft' && $canEdit)
            <form method="POST" action="{{ route('admin.payroll.reopen', $slip) }}">@csrf<button type="submit" class="px-5 py-2.5 border border-red-300 text-red-600 rounded-xl text-sm font-bold hover:bg-red-50">{{ $slip->status === 'paid' ? 'Not Paid' : 'Reopen' }}</button></form>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm"><x-payslip-lines :slip="$slip" /></div>

    @if($slip->status === 'draft' && $canEdit)
    <form method="POST" action="{{ route('admin.payroll.update', $slip) }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-3">
        @csrf @method('PUT')
        <div>
            <h3 class="font-bold text-slate-900">Only This Month</h3>
            <p class="text-xs text-slate-500">For example a bonus, or an advance to take back. These lines stay when you prepare the month again.</p>
        </div>
        @for($i = 0; $i < $rows; $i++)
        @php $line = $slip->adjustments[$i] ?? null; @endphp
        <div class="grid grid-cols-7 gap-2">
            <input type="text" name="adjustments[{{ $i }}][label]" value="{{ old("adjustments.{$i}.label", $line['label'] ?? '') }}" maxlength="100" placeholder="What for" aria-label="What line {{ $i + 1 }} is for" class="col-span-3 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
            <select name="adjustments[{{ $i }}][kind]" aria-label="Add or take off, line {{ $i + 1 }}" class="col-span-2 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 pr-8 text-sm">
                @foreach(['add' => 'Add', 'take' => 'Take off'] as $kind => $label)<option value="{{ $kind }}" @selected(old("adjustments.{$i}.kind", ($line['amount'] ?? 0) < 0 ? 'take' : 'add') === $kind)>{{ $label }}</option>@endforeach
            </select>
            <input type="number" name="adjustments[{{ $i }}][amount]" value="{{ old("adjustments.{$i}.amount", $line ? abs($line['amount']) : '') }}" min="1" step="0.01" placeholder="Amount" aria-label="Amount of line {{ $i + 1 }}" class="col-span-2 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
        </div>
        @endfor
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save</button>
    </form>
    @elseif($slip->status === 'draft')
    <p class="text-sm text-slate-500">Someone else must change your own payslip.</p>
    @endif
</div>
@endsection
