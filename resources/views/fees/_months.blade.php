{{-- Every payment under the month it was for, so one payment for three months shows as three. Expects $months: bills by month. --}}
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5">
        <h3 class="font-bold text-slate-900">Payments by Month</h3>
        <p class="text-sm text-slate-500">When one payment covers several months, each month shows its own share.</p>
    </div>
    @foreach($months as $bills)
    @php
    $payments = $bills->flatMap(fn ($bill) => $bill->payments->where('status', 'success')->map(fn ($payment) => ['bill' => $bill, 'payment' => $payment]))
        ->sortBy(fn ($row) => [$row['payment']->paid_at->format('Y-m-d'), $row['payment']->id]);
    $due = $bills->whereIn('status', \App\Models\Invoice::UNPAID)->sum(fn ($bill) => $bill->amountDue());
    @endphp
    <section class="border-t border-slate-200">
        <div class="flex items-center justify-between gap-3 flex-wrap bg-slate-50 px-5 py-3">
            <h4 class="text-sm font-bold text-slate-900">{{ $bills->first()->month()->format('F Y') }}</h4>
            <p class="text-xs text-slate-600">
                Billed @money($bills->sum('net_amount')) •
                <span class="font-bold text-emerald-700">Paid @money($payments->sum(fn ($row) => $row['payment']->amount))</span>
                @if($due > 0) • <span class="font-bold text-red-600">Due @money($due)</span>@endif
            </p>
        </div>
        @forelse($payments as ['bill' => $bill, 'payment' => $payment])
        <div class="flex items-center justify-between gap-3 px-5 py-3 border-t border-slate-100">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-slate-900">{{ $bill->title }}</p>
                <p class="text-xs text-slate-500 break-words">{{ $payment->paid_at->format('M d, Y') }} • {{ $payment->method_label }}{{ $payment->bookReceipt ? " • Book receipt {$payment->bookReceipt->number}" : '' }} • Ref: {{ $payment->transaction_id }}</p>
            </div>
            <div class="text-right flex-shrink-0">
                <p class="text-sm font-bold text-emerald-600">@money($payment->amount)</p>
                <a href="{{ route('fees.receipt', $payment) }}" target="_blank" class="text-xs text-primary font-bold hover:underline">Receipt</a>
            </div>
        </div>
        @empty
        <p class="px-5 py-3 text-sm text-slate-500 border-t border-slate-100">No payments for this month.</p>
        @endforelse
    </section>
    @endforeach
</div>
