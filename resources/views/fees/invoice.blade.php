@extends('layouts.app')
@section('title', 'Invoice — ' . $invoice->invoice_number)

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('fees.index') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">Invoice #{{ $invoice->invoice_number }}</h2>
        @php
        $sbadge = ['paid'=>'bg-emerald-50 text-emerald-700 border-emerald-200','partial'=>'bg-blue-50 text-blue-700 border-blue-200','pending'=>'bg-amber-50 text-amber-700 border-amber-200','overdue'=>'bg-red-50 text-red-700 border-red-200'][$invoice->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
        @endphp
        <span class="ml-auto px-3 py-1.5 rounded-full text-xs font-bold border {{ $sbadge }} capitalize">{{ $invoice->status }}</span>
    </div>

    {{-- Invoice card --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        {{-- Navy header --}}
        <div class="bg-primary px-6 py-5 text-white">
            <div class="flex justify-between items-start">
                <div>
                    <p class="text-white/60 text-xs uppercase font-bold tracking-wider">Invoice</p>
                    <p class="text-2xl font-black mt-1">{{ $invoice->invoice_number }}</p>
                </div>
                <div class="text-right">
                    <p class="text-white/60 text-xs uppercase font-bold tracking-wider">Amount Due</p>
                    <p class="text-2xl font-black mt-1">${{ number_format($invoice->amountDue(), 2) }}</p>
                </div>
            </div>
        </div>

        <div class="p-6 space-y-5">
            {{-- Billed to --}}
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Billed To</p>
                    <p class="font-bold text-slate-900">{{ $invoice->student->user->name }}</p>
                    <p class="text-sm text-slate-500">{{ $invoice->student->student_id }}</p>
                    <p class="text-sm text-slate-500">{{ $invoice->student->gradeLevel?->name }}</p>
                </div>
                <div>
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Details</p>
                    <p class="text-sm text-slate-700"><span class="font-bold">Issue Date:</span> {{ $invoice->created_at->format('M d, Y') }}</p>
                    <p class="text-sm text-slate-700"><span class="font-bold">Due Date:</span> {{ $invoice->due_date->format('M d, Y') }}</p>
                    <p class="text-sm text-slate-700"><span class="font-bold">Academic Year:</span> {{ $invoice->academicYear->name ?? '—' }}</p>
                </div>
            </div>

            <hr class="border-slate-100">

            {{-- Line items --}}
            <div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-100">
                            <th class="text-left py-2 text-xs font-bold text-slate-500 uppercase">Description</th>
                            <th class="text-right py-2 text-xs font-bold text-slate-500 uppercase">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-b border-slate-50">
                            <td class="py-3 font-medium text-slate-900">{{ $invoice->feeType->name }}</td>
                            <td class="py-3 text-right text-slate-900">${{ number_format($invoice->amount, 2) }}</td>
                        </tr>
                        @if($invoice->discount_amount > 0)
                        <tr class="border-b border-slate-50">
                            <td class="py-3 text-emerald-600">Discount {{ $invoice->discount_type === 'scholarship' ? '(Scholarship)' : '' }}</td>
                            <td class="py-3 text-right text-emerald-600">-${{ number_format($invoice->discount_amount, 2) }}</td>
                        </tr>
                        @endif
                        <tr class="font-bold">
                            <td class="py-3">Net Total</td>
                            <td class="py-3 text-right">${{ number_format($invoice->net_amount, 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Payment history --}}
            @if($invoice->payments->count() > 0)
            <div>
                <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-3">Payment History</p>
                <div class="space-y-2">
                    @foreach($invoice->payments as $payment)
                    <div class="flex items-center justify-between py-2 border-b border-slate-50">
                        <div>
                            <p class="text-sm font-semibold text-slate-900">{{ $payment->created_at->format('M d, Y') }}</p>
                            <p class="text-xs text-slate-500">{{ $payment->paymentMethod?->name ?? ucfirst($payment->payment_method_type ?? 'payment') }} • Ref: {{ $payment->reference_number }}</p>
                        </div>
                        <span class="font-bold text-emerald-600">${{ number_format($payment->amount, 2) }}</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Pay section --}}
            @if($invoice->amountDue() > 0)
            <div class="bg-slate-50 rounded-xl p-4">
                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">Make Payment</p>
                <form method="POST" action="{{ route('fees.pay.process', $invoice) }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Amount</label>
                            <input type="number" name="amount" value="{{ $invoice->amountDue() }}" step="0.01" max="{{ $invoice->amountDue() }}"
                                   class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Payment Method</label>
                            <select name="payment_method_id" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                                <option value="">Select method...</option>
                                @foreach($paymentMethods as $pm)
                                <option value="{{ $pm->id }}">{{ $pm->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined" style="font-size:18px">payments</span>
                        Pay ${{ number_format($invoice->amountDue(), 2) }}
                    </button>
                </form>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
