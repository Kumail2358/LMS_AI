@extends('layouts.app')
@section('title', 'Invoice — ' . $invoice->invoice_number)

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ auth()->user()->can('fees.view') ? route('admin.fees') : route('fees.student', $invoice->student) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">Invoice #{{ $invoice->invoice_number }}</h2>
        @php
        $sbadge = ['paid'=>'bg-emerald-50 text-emerald-700 border-emerald-200','partial'=>'bg-blue-50 text-blue-700 border-blue-200','pending'=>'bg-amber-50 text-amber-700 border-amber-200','overdue'=>'bg-red-50 text-red-700 border-red-200'][$invoice->display_status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
        @endphp
        <a href="{{ route('fees.invoice.print', $invoice) }}" target="_blank" class="ml-auto text-xs text-primary font-bold hover:underline">Print Challan</a>
        <span class="px-3 py-1.5 rounded-full text-xs font-bold border {{ $sbadge }} capitalize">{{ $invoice->display_status }}</span>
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
                    <p class="text-2xl font-black mt-1">@money($invoice->amountDue())</p>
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
                        @foreach($invoice->lines() as $line)
                        <tr class="border-b border-slate-50">
                            <td class="py-3 font-medium text-slate-900">{{ $line['name'] }}</td>
                            <td class="py-3 text-right text-slate-900">@money($line['amount'])</td>
                        </tr>
                        @endforeach
                        @foreach($invoice->discounts() as $line)
                        <tr class="border-b border-slate-50">
                            <td class="py-3 text-emerald-600">{{ $line['name'] }}</td>
                            <td class="py-3 text-right text-emerald-600">-@money($line['amount'])</td>
                        </tr>
                        @endforeach
                        @if($invoice->fine > 0)
                        <tr class="border-b border-slate-50">
                            <td class="py-3 text-red-600">Fine</td>
                            <td class="py-3 text-right text-red-600">@money($invoice->fine)</td>
                        </tr>
                        @endif
                        @if($invoice->late_fine > 0)
                        <tr class="border-b border-slate-50">
                            <td class="py-3 text-red-600">
                                Late fine
                                @if($invoice->amountDue() > 0 && auth()->user()->can('fees.manage'))
                                <form method="POST" action="{{ route('admin.fees.late-fine.waive', $invoice) }}" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="ml-2 text-xs text-primary font-bold hover:underline">Remove</button>
                                </form>
                                @endif
                            </td>
                            <td class="py-3 text-right text-red-600">@money($invoice->late_fine)</td>
                        </tr>
                        @endif
                        <tr class="font-bold">
                            <td class="py-3">Net Total</td>
                            <td class="py-3 text-right">@money($invoice->net_amount)</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            @include('fees._stamp')

            {{-- Payment history --}}
            @if($invoice->payments->count() > 0)
            <div>
                <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-3">Payment History</p>
                <div class="space-y-2">
                    @foreach($invoice->payments as $payment)
                    <div class="flex items-center justify-between py-2 border-b border-slate-50">
                        <div>
                            <p class="text-sm font-semibold text-slate-900">{{ $payment->paid_at->format('M d, Y') }}</p>
                            <p class="text-xs text-slate-500">{{ $payment->method_label }} • Ref: {{ $payment->transaction_id }}</p>
                            @if($payment->bookReceipt || (auth()->user()->can('fees.manage') && $payment->status === 'success' && isset(\App\Models\Payment::OFFICE_METHODS[$payment->gateway])))
                            <div class="text-xs text-slate-500">Book receipt {{ $payment->bookReceipt->number ?? 'not entered' }}
                                @if(auth()->user()->can('fees.manage') && isset(\App\Models\Payment::OFFICE_METHODS[$payment->gateway]))
                                <details class="inline-block align-top"><summary class="cursor-pointer text-primary font-bold hover:underline">Change</summary>
                                    <form method="POST" action="{{ route('admin.fees.book-number', $payment) }}" class="flex gap-2 mt-2">
                                        @csrf @method('PUT')
                                        <input type="number" name="book_number" min="1" value="{{ $payment->bookReceipt?->number }}" aria-label="Book receipt number" class="w-32 bg-white border border-slate-200 rounded-lg px-3 py-1.5 text-sm">
                                        <button type="submit" class="px-3 py-1.5 bg-primary text-white rounded-lg font-bold">Save</button>
                                    </form>
                                </details>
                                @endif
                            </div>
                            @endif
                        </div>
                        <div class="text-right">
                            <span class="font-bold text-emerald-600">@money($payment->amount)</span>
                            @if($payment->status === 'success')
                            <a href="{{ route('fees.receipt', $payment) }}" target="_blank" class="block text-xs text-primary font-bold hover:underline">Receipt</a>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Record payment (school office only) --}}
            @if($invoice->amountDue() > 0 && $invoice->status !== 'waived')
            @if(auth()->user()->can('fees.manage'))
            <form method="POST" action="{{ route('admin.fees.payment.store', $invoice) }}" class="bg-slate-50 rounded-xl p-4 space-y-3">
                @csrf
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Record a Payment</p>
                    <a href="{{ route('fees.student', $invoice->student) }}#collect" class="text-xs text-primary font-bold hover:underline">Pay several vouchers together</a>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <x-field name="amount" label="Amount received" type="number" step="0.01" min="0.01" :max="$invoice->amountDue()" :value="$invoice->amountDue()" required />
                    <x-field name="method" label="Paid by" :options="\App\Models\Payment::OFFICE_METHODS" required />
                    <x-field name="paid_at" label="Date received" type="date" :max="today()->toDateString()" :value="today()->toDateString()" required />
                    <x-field name="transaction_id" label="Reference number" placeholder="Bank or wallet reference" />
                    <x-field name="book_number" label="Book receipt no" type="number" min="1" :value="$nextBookNumber" />
                </div>
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Record Payment</button>
            </form>
            @else
            @if($invoice->oneBillNumber())
            <div class="bg-slate-50 rounded-xl p-4 text-sm text-slate-600 space-y-1">
                <p>To pay from your phone, open your bank or wallet app, choose 1BILL and enter this number:</p>
                <p class="text-lg font-black text-slate-900 select-all">{{ $invoice->oneBillNumber() }}</p>
                <p>The payment shows here soon after. Your bank may add a small charge.</p>
            </div>
            @endif
            <p class="bg-slate-50 rounded-xl p-4 text-sm text-slate-600">Pay at the school office and quote the invoice number. The payment shows here once the office records it.</p>
            @endif
            @endif

            @if($invoice->payments->isEmpty() && auth()->user()->can('fees.manage'))
            <form method="POST" action="{{ route('admin.fees.invoice.destroy', $invoice) }}" onsubmit="return confirm('Delete this invoice?')" class="text-right">
                @csrf @method('DELETE')
                <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete Invoice</button>
            </form>
            @endif
        </div>
    </div>
</div>
@endsection
