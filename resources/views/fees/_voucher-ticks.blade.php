{{-- Ticking for the form with id "collect": a voucher ticks every earlier one, and the amount follows the ticks. --}}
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
        form.dispatchEvent(new Event('vouchers-changed'));
    };

    // Each child's ticked vouchers always run from the oldest without a gap.
    boxes.forEach((box, index) => box.addEventListener('change', () => {
        boxes.forEach((other, place) => {
            if (other.dataset.child !== box.dataset.child) return;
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
