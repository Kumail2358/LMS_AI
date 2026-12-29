{{-- Shown once, right after a checkout. Expects $student, $unpaid and $paid, the payments just recorded. --}}
<div class="max-w-lg mx-auto bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
    <div class="text-center">
        <span class="material-symbols-outlined text-emerald-500" style="font-size:48px">check_circle</span>
        <h3 class="text-lg font-black text-slate-900">Payment complete</h3>
        <p class="text-sm text-slate-500">{{ $paid->first()->receipt_number }} • {{ $paid->first()->method_label }}</p>
    </div>
    <div class="divide-y divide-slate-100 text-sm">
        @foreach($paid as $part)
        <div class="flex justify-between gap-3 py-2"><span>{{ $part->invoice->title }}</span><span class="font-bold">@money($part->amount)</span></div>
        @endforeach
        <div class="flex justify-between gap-3 py-3 text-lg font-black text-slate-900"><span>Total paid</span><span>@money($paid->sum('amount'))</span></div>
        @if(session('change') > 0)
        <div class="flex justify-between gap-3 py-3 text-lg font-black text-amber-700"><span>Change to give back</span><span>@money(session('change'))</span></div>
        @endif
    </div>
    <div class="grid grid-cols-2 gap-3 text-center text-sm font-bold">
        <a href="{{ route('fees.receipt', $paid->first()) }}" target="_blank" class="py-3 border border-slate-200 rounded-xl text-slate-700 hover:border-primary hover:text-primary transition-colors">Print Receipt</a>
        <a href="{{ route('admin.fee-checkout') }}" class="py-3 bg-primary text-white rounded-xl hover:opacity-90 transition-opacity">Next Student</a>
    </div>
    @if($unpaid->isNotEmpty())
    <p class="text-center text-sm text-slate-500">Still due: @money($unpaid->sum(fn ($invoice) => $invoice->amountDue())).
        <a href="{{ route('admin.fee-checkout', ['student' => $student->id]) }}" class="text-primary font-bold hover:underline">Take another payment</a></p>
    @endif
</div>
