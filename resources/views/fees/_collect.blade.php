{{-- The office takes one payment for several of the student's vouchers. Expects $student and $unpaid, oldest first. --}}
@php $ticked = array_map('intval', (array) old('invoice_ids', [])); @endphp
<form id="collect" method="POST" action="{{ route('admin.fees.group-payment.store', $student) }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
    @csrf
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div>
            <h3 class="font-bold text-slate-900">Collect Payment</h3>
            <p class="text-sm text-slate-500">Vouchers are paid oldest first. Ticking one also ticks every voucher before it.</p>
        </div>
        <label class="flex items-center gap-2 text-sm font-bold text-slate-700 cursor-pointer">
            <input type="checkbox" id="collect-all" class="rounded border-slate-300 text-primary focus:ring-primary">
            Pay all (@money($unpaid->sum(fn ($invoice) => $invoice->amountDue())))
        </label>
    </div>

    <div class="border border-slate-200 rounded-xl divide-y divide-slate-100">
        @foreach($unpaid as $invoice)
        <label class="flex items-center gap-3 px-4 py-3 cursor-pointer hover:bg-slate-50">
            <input type="checkbox" name="invoice_ids[]" value="{{ $invoice->id }}" data-due="{{ number_format($invoice->amountDue(), 2, '.', '') }}" @checked(in_array($invoice->id, $ticked, true)) class="rounded border-slate-300 text-primary focus:ring-primary">
            <span class="flex-1 min-w-0">
                <span class="block text-sm font-bold text-slate-900">{{ $invoice->title }}</span>
                <span class="block text-xs {{ $invoice->isOverdue() ? 'text-red-600 font-bold' : 'text-slate-500' }}">
                    Due {{ $invoice->due_date->format('M d, Y') }}{{ $invoice->late_fine > 0 ? ' • includes late fine' : '' }}{{ $invoice->status === 'partial' ? ' • partly paid' : '' }}
                </span>
            </span>
            <span class="text-sm font-bold text-slate-900">@money($invoice->amountDue())</span>
        </label>
        @endforeach
    </div>
    @error('invoice_ids')<p class="text-red-500 text-xs">{{ $message }}</p>@enderror

    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <x-field name="amount" label="Amount received" type="number" step="0.01" min="0.01" required />
        <x-field name="method" label="Paid by" :options="\App\Models\Payment::OFFICE_METHODS" required />
        <x-field name="paid_at" label="Date received" type="date" :max="today()->toDateString()" :value="today()->toDateString()" required />
        <x-field name="transaction_id" label="Reference number" placeholder="Bank or wallet reference" />
    </div>
    <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Record Payment</button>
</form>

@push('scripts')
<script>
(() => {
    const form   = document.getElementById('collect');
    const boxes  = [...form.querySelectorAll('[name="invoice_ids[]"]')];
    const all    = document.getElementById('collect-all');
    const amount = form.elements.amount;

    const showAll = () => {
        const count = boxes.filter(box => box.checked).length;
        all.checked = count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
    };
    const changed = () => {
        const total = boxes.reduce((sum, box) => sum + (box.checked ? Number(box.dataset.due) : 0), 0);
        amount.value = total ? total.toFixed(2) : '';
        showAll();
    };

    // The ticked vouchers always run from the oldest without a gap.
    boxes.forEach((box, index) => box.addEventListener('change', () => {
        boxes.forEach((other, place) => {
            if (box.checked && place < index) other.checked = true;
            if (!box.checked && place > index) other.checked = false;
        });
        changed();
    }));
    all.addEventListener('change', () => {
        boxes.forEach(box => { box.checked = all.checked; });
        changed();
    });
    showAll();
})();
</script>
@endpush
