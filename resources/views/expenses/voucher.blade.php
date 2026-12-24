@extends('layouts.app')
@section('title', 'Voucher')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center justify-between gap-3 flex-wrap print:hidden">
        <a href="{{ route('admin.expenses', ['month' => $expense->spent_on->format('Y-m')]) }}" class="text-xs text-primary font-bold hover:underline">Back to {{ $expense->spent_on->format('F Y') }}</a>
        <button type="button" onclick="window.print()" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Print</button>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <div class="text-center mb-5">
            <h2 class="text-xl font-black text-slate-900">{{ $expense->institution->name }}</h2>
            <p class="text-sm text-slate-500">{{ $expense->campus->name }}</p>
            <p class="font-bold mt-2">Payment Voucher {{ $expense->voucher_number }}</p>
            @if($expense->cancelled_at)<p class="text-red-600 font-black uppercase mt-1">Cancelled</p>@endif
        </div>
        <dl class="text-sm divide-y divide-slate-100">
            @foreach(array_filter([
                'Date'        => $expense->spent_on->format('d M Y'),
                'Paid to'     => $expense->payee,
                'Category'    => $expense->category->name,
                'What for'    => $expense->description,
                'Paid by'     => $expense->method_label . ($expense->reference ? ", {$expense->reference}" : ''),
                'Recorded by' => $expense->recorder?->name,
                'Cancelled'   => $expense->cancelled_at ? "{$expense->cancelled_at->format('d M Y')} by {$expense->canceller?->name}: {$expense->cancel_reason}" : null,
            ]) as $label => $text)
            <div class="flex gap-4 py-2.5"><dt class="w-32 text-slate-500">{{ $label }}</dt><dd class="flex-1 text-slate-900">{{ $text }}</dd></div>
            @endforeach
            <div class="flex gap-4 py-3 text-lg font-black"><dt class="w-32">Amount</dt><dd class="flex-1 {{ $expense->cancelled_at ? 'line-through' : '' }}">@money($expense->amount)</dd></div>
        </dl>
        <div class="hidden print:flex justify-between mt-16 text-xs"><span class="border-t border-black pt-1 px-6">Approved by</span><span class="border-t border-black pt-1 px-6">Received by</span></div>
    </div>

    @if($expense->bill_path)
    <a href="{{ route('admin.expenses.bill', $expense) }}" class="print:hidden inline-block text-sm text-primary font-bold hover:underline">Download the bill: {{ $expense->bill_name }}</a>
    @endif

    @if(!$expense->cancelled_at)
    <form method="POST" action="{{ route('admin.expenses.cancel', $expense) }}" class="print:hidden bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf
        <p class="text-xs text-slate-500">A voucher cannot be changed. If something is wrong, cancel it and write a new one. The number stays in the list.</p>
        <x-field name="cancel_reason" label="Reason" maxlength="255" required />
        <button type="submit" class="px-5 py-2.5 border border-red-300 text-red-600 rounded-xl text-sm font-bold hover:bg-red-50">Cancel Voucher</button>
    </form>
    @endif
</div>
@endsection
