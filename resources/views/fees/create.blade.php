@extends('layouts.app')
@section('title', 'New Invoice')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.fees') }}" class="text-xs text-primary font-bold hover:underline">Back to fees</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">New Invoice</h2>
        <p class="text-sm text-slate-500">For all the fees of a month together, use <a href="{{ route('admin.fees.challans') }}" class="text-primary font-bold hover:underline">Monthly Challans</a>.</p>
    </div>

    <form method="POST" action="{{ route('admin.fees.invoice.store') }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-5">
        @csrf
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label for="field-fee_type_id" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Fee type *</label>
                <select id="field-fee_type_id" name="fee_type_id" required
                        class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                    <option value="">Choose a fee type</option>
                    @foreach($feeTypes as $feeType)
                    <option value="{{ $feeType->id }}" data-amount="{{ $feeType->default_amount }}" data-once="{{ $feeType->frequency === 'once' ? 1 : '' }}" @selected(old('fee_type_id') == $feeType->id)>{{ $feeType->name }}</option>
                    @endforeach
                </select>
            </div>
            <x-field name="amount" label="Amount" type="number" min="0.01" step="0.01" required />
            <x-field name="discount" label="Discount" type="number" min="0" step="0.01" />
            <x-field name="fine" label="Fine" type="number" min="0" step="0.01" />
            <x-field name="due_date" label="Due date" type="date" required />
            <x-field name="academic_year_id" label="Academic year" placeholder="None" :options="$academicYears->pluck('name', 'id')" :value="$academicYears->firstWhere('is_current', true)?->id" />
        </div>
        <x-field name="notes" label="Notes" />
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="use_discounts" id="use-discounts" value="1" checked class="mt-0.5 rounded border-slate-300 text-primary focus:ring-primary">
            <span>Also take off each student's own discount and scholarships. <span class="text-slate-500">Untick it for a one time fee, such as admission.</span></span>
        </label>

        <div>
            <div class="flex items-end justify-between gap-3 mb-2">
                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Students *</p>
                <div class="flex items-center gap-3">
                    <select id="grade-filter" aria-label="Filter by grade" class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 text-xs">
                        <option value="">All grades</option>
                        @foreach($gradeLevels as $level)
                        <option value="{{ $level->id }}">{{ $level->name }}</option>
                        @endforeach
                    </select>
                    <button type="button" id="select-shown" class="text-xs text-primary font-bold hover:underline">Select all shown</button>
                </div>
            </div>
            <x-student-picker :students="$students" />
        </div>

        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Create Invoices</button>
    </form>
</div>

<script>
const rows = [...document.querySelectorAll('[data-student-grade]')];
document.getElementById('grade-filter').addEventListener('change', event => {
    rows.forEach(row => {
        const shown = !event.target.value || row.dataset.studentGrade === event.target.value;
        row.classList.toggle('hidden', !shown);
        // A hidden student must not be billed by accident.
        if (!shown) row.querySelector('input').checked = false;
    });
});
document.getElementById('select-shown').addEventListener('click', () => {
    rows.filter(row => !row.classList.contains('hidden')).forEach(row => row.querySelector('input').checked = true);
});
document.getElementById('field-fee_type_id').addEventListener('change', event => {
    document.getElementById('field-amount').value = event.target.selectedOptions[0].dataset.amount ?? '';
    document.getElementById('use-discounts').checked = !event.target.selectedOptions[0].dataset.once;
});
</script>
@endsection
