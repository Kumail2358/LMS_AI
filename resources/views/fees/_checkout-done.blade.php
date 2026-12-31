{{-- Shown once, right after a checkout. Expects $student, $unpaid by child, and $paid: the payments just recorded, by receipt. --}}
<div class="max-w-lg mx-auto bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
    <div class="text-center">
        <span class="material-symbols-outlined text-emerald-500" style="font-size:48px">check_circle</span>
        <h3 class="text-lg font-black text-slate-900">Payment complete</h3>
        <p class="text-sm text-slate-500">{{ $paid->map(fn ($parts) => $parts->first()->receipt_number)->join(', ') }} • {{ $paid->first()->first()->method_label }}</p>
    </div>
    <div class="divide-y divide-slate-100 text-sm">
        @foreach($paid as $parts)
        @if($paid->count() > 1 || $parts->first()->invoice->student_id !== $student->id)
        <div class="flex justify-between gap-3 pt-3 pb-2 font-bold text-slate-900">
            <span>{{ $parts->first()->invoice->student->user->name }}</span>
            <a href="{{ route('fees.receipt', $parts->first()) }}" target="_blank" class="text-primary hover:underline">{{ $parts->first()->receipt_number }}</a>
        </div>
        @endif
        @foreach($parts as $part)
        <div class="flex justify-between gap-3 py-2"><span>{{ $part->invoice->title }}</span><span class="font-bold">@money($part->amount)</span></div>
        @endforeach
        @endforeach
        <div class="flex justify-between gap-3 py-3 text-lg font-black text-slate-900"><span>Total paid</span><span>@money($paid->flatten()->sum('amount'))</span></div>
        @if(session('change') > 0)
        <div class="flex justify-between gap-3 py-3 text-lg font-black text-amber-700"><span>Change to give back</span><span>@money(session('change'))</span></div>
        @endif
    </div>
    <div class="grid grid-cols-2 gap-3 text-center text-sm font-bold">
        <a href="{{ $paid->count() > 1 ? route('admin.fee-checkout.receipts', ['payments' => $paid->map(fn ($parts) => $parts->first()->id)->all()]) : route('fees.receipt', $paid->first()->first()) }}" target="_blank" class="py-3 border border-slate-200 rounded-xl text-slate-700 hover:border-primary hover:text-primary transition-colors">{{ $paid->count() > 1 ? "Print {$paid->count()} Receipts" : 'Print Receipt' }}</a>
        <a href="{{ route('admin.fee-checkout') }}" class="py-3 bg-primary text-white rounded-xl hover:opacity-90 transition-opacity">Next Student</a>
    </div>
    @if($unpaid->isNotEmpty())
    <p class="text-center text-sm text-slate-500">Still due: @money($unpaid->flatten()->sum(fn ($invoice) => $invoice->amountDue())).
        <a href="{{ route('admin.fee-checkout', ['student' => $student->id]) }}" class="text-primary font-bold hover:underline">Take another payment</a></p>
    @endif
</div>
