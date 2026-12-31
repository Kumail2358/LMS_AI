{{-- Vouchers on the left, the bill and the checkout on the right. Expects $student, $family, $unpaid by child, oldest first, and $ticked. --}}
@php
$ticked = array_map('intval', (array) old('invoice_ids', $ticked));
$ready  = $unpaid->flatten()->whereIn('id', $ticked)->sum(fn ($invoice) => $invoice->amountDue());
@endphp
<form id="collect" method="POST" action="{{ route('admin.fees.group-payment.store', $student) }}" class="grid lg:grid-cols-5 gap-5 items-start">
    @csrf
    <div class="lg:col-span-3 space-y-3">
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <p class="text-sm text-slate-500">Vouchers are paid oldest first, so picking one also picks every one before it.{{ $family->count() > 1 ? ' Each child gets a receipt of their own.' : '' }}</p>
            <label class="flex items-center gap-2 text-sm font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" id="collect-all" class="rounded border-slate-300 text-primary focus:ring-primary">
                Pay all (@money($unpaid->flatten()->sum(fn ($invoice) => $invoice->amountDue())))
            </label>
        </div>
        @foreach($family as $child)
        @if($family->count() > 1)
        <h3 class="pt-2 font-bold text-slate-900">{{ $child->user->name }}
            <span class="text-xs font-normal text-slate-500">{{ $child->student_id }} • {{ $child->gradeLevel?->name }}</span></h3>
        @endif
        @if($unpaid->has($child->id))
        <div class="grid sm:grid-cols-2 gap-3">
            @foreach($unpaid[$child->id] as $invoice)
            <label class="flex items-start gap-3 bg-white rounded-xl border-2 border-slate-200 p-4 shadow-sm cursor-pointer hover:border-primary-light has-[:checked]:border-primary has-[:checked]:bg-blue-50 transition-colors">
                <input type="checkbox" name="invoice_ids[]" value="{{ $invoice->id }}" data-title="{{ $invoice->title }}" data-child="{{ $child->id }}" data-name="{{ $child->user->name }}" data-due="{{ number_format($invoice->amountDue(), 2, '.', '') }}" @checked(in_array($invoice->id, $ticked, true)) class="mt-1 rounded border-slate-300 text-primary focus:ring-primary">
                <span class="min-w-0">
                    <span class="block text-sm font-bold text-slate-900">{{ $invoice->title }}</span>
                    <span class="block text-lg font-black text-slate-900">@money($invoice->amountDue())</span>
                    <span class="block text-xs {{ $invoice->isOverdue() ? 'text-red-600 font-bold' : 'text-slate-500' }}">
                        Due {{ $invoice->due_date->format('M d, Y') }}{{ $invoice->late_fine > 0 ? ' • includes late fine' : '' }}{{ $invoice->status === 'partial' ? ' • partly paid' : '' }}
                    </span>
                </span>
            </label>
            @endforeach
        </div>
        @else
        <p class="text-sm text-slate-500">Nothing to pay.</p>
        @endif
        @endforeach
    </div>

    <div class="lg:col-span-2 lg:sticky lg:top-20 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="bg-primary text-white px-5 py-4 flex items-end justify-between gap-3">
            <span class="text-sm font-bold">Total</span>
            <span id="checkout-total" class="text-3xl font-black" aria-live="polite"></span>
        </div>
        <div class="p-5 space-y-4">
            <div id="checkout-lines" class="divide-y divide-slate-100 text-sm text-slate-700"></div>

            <fieldset>
                <legend class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Paid by</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach(\App\Models\Payment::OFFICE_METHODS as $method => $label)
                    <label class="border-2 border-slate-200 rounded-xl py-3 text-center text-sm font-bold text-slate-700 cursor-pointer hover:border-primary-light has-[:checked]:border-primary has-[:checked]:bg-primary has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary has-[:focus-visible]:ring-offset-2 transition-colors">
                        <input type="radio" name="method" value="{{ $method }}" @checked(old('method', 'cash') === $method) class="sr-only">{{ $label }}
                    </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid grid-cols-2 gap-3">
                <x-field name="amount" label="Paying now" type="number" :value="$ready > 0 ? number_format($ready, 2, '.', '') : null" step="0.01" min="0.01" required />
                <div data-cash><x-field name="tendered" label="Cash given" type="number" step="0.01" min="0" /></div>
                <div data-other class="hidden"><x-field name="transaction_id" label="Reference no" placeholder="Bank or wallet" /></div>
            </div>
            <x-field name="paid_at" label="Date received" type="date" :max="today()->toDateString()" :value="today()->toDateString()" required />

            <div>
                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Book receipt no</p>
                <p class="text-xs text-slate-500 mb-2">The number on the paper receipt. Leave it empty if you did not write one.</p>
                <div class="space-y-2">
                    @foreach($family->whereIn('id', $unpaid->keys()) as $child)
                    @php $typed = old("book_numbers.{$child->id}"); @endphp
                    <div data-book="{{ $child->id }}">
                        <label class="flex items-center gap-3 text-sm text-slate-700">
                            <span class="flex-1 min-w-0 truncate {{ $family->count() > 1 ? '' : 'sr-only' }}">{{ $child->user->name }}</span>
                            <input type="number" name="book_numbers[{{ $child->id }}]" min="1" value="{{ $typed ?? $nextBookNumbers[$child->campus_id] }}" data-campus="{{ $child->campus_id }}" data-next="{{ $nextBookNumbers[$child->campus_id] }}" @if(old('invoice_ids')) data-typed @endif
                                   class="{{ $family->count() > 1 ? 'w-36' : 'w-full' }} bg-slate-50 border {{ $errors->has("book_numbers.{$child->id}") ? 'border-red-400' : 'border-slate-200' }} rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        </label>
                        @error("book_numbers.{$child->id}")<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="flex items-center justify-between text-lg font-black" data-cash>
                <span id="checkout-change-label" class="text-slate-700">Change</span>
                <span id="checkout-change" class="text-amber-700" aria-live="polite"></span>
            </div>
            <button type="submit" class="w-full py-4 bg-emerald-600 text-white rounded-xl font-black hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">Checkout</button>
        </div>
    </div>
</form>

@include('fees._voucher-ticks')
@push('scripts')
<script>
(() => {
    const form   = document.getElementById('collect');
    const button = form.querySelector('button[type="submit"]');
    const lines  = document.getElementById('checkout-lines');
    const prefix = @js(\Illuminate\Support\Str::before($student->institution->formatMoney(0), '0'));
    const money  = value => prefix + value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const severalChildren = @js($family->count() > 1);

    const show = () => {
        const picked = [...form.querySelectorAll('[name="invoice_ids[]"]:checked')];
        document.getElementById('checkout-total').textContent = money(picked.reduce((sum, box) => sum + Number(box.dataset.due), 0));
        lines.replaceChildren(...picked.map(box => {
            const line  = document.createElement('div');
            const title = document.createElement('span');
            const due   = document.createElement('span');
            line.className    = 'flex justify-between gap-3 py-2';
            title.textContent = severalChildren ? `${box.dataset.name}, ${box.dataset.title}` : box.dataset.title;
            due.textContent   = money(Number(box.dataset.due));
            due.className     = 'font-bold';
            line.append(title, due);
            return line;
        }));
        if (!picked.length) lines.textContent = 'Pick the vouchers to pay.';

        // Children being paid for take the next numbers in turn, until the cashier types one.
        const numbered = {};
        form.querySelectorAll('[data-book]').forEach(row => {
            const input = row.querySelector('input');
            const used  = picked.some(box => box.dataset.child === row.dataset.book);
            row.classList.toggle('hidden', !used);
            input.disabled = !used;
            if (used && input.dataset.next && !('typed' in input.dataset)) {
                input.value = Number(input.dataset.next) + (numbered[input.dataset.campus] ?? 0);
            }
            if (used) numbered[input.dataset.campus] = (numbered[input.dataset.campus] ?? 0) + 1;
        });

        const cash = form.elements.method.value === 'cash';
        form.querySelectorAll('[data-cash]').forEach(part => part.classList.toggle('hidden', !cash));
        form.querySelectorAll('[data-other]').forEach(part => part.classList.toggle('hidden', cash));
        // Hidden fields are not sent, so what was typed for another method is left behind.
        form.elements.tendered.disabled       = !cash;
        form.elements.transaction_id.disabled = cash;

        const given  = form.elements.tendered.value;
        const change = given === '' ? 0 : Math.round((Number(given) - Number(form.elements.amount.value)) * 100) / 100;
        document.getElementById('checkout-change-label').textContent = change < 0 ? 'Short by' : 'Change';
        document.getElementById('checkout-change').textContent       = money(Math.abs(change));
        button.disabled = !picked.length || (cash && change < 0);
    };

    form.querySelectorAll('[data-book] input').forEach(input => input.addEventListener('input', () => { input.dataset.typed = ''; }));
    ['input', 'change', 'vouchers-changed'].forEach(event => form.addEventListener(event, show));
    // A second click must not take the money twice.
    form.addEventListener('submit', () => { button.disabled = true; });
    window.addEventListener('pageshow', show);
    show();
})();
</script>
@endpush
