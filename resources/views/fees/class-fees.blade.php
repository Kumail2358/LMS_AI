@extends('layouts.app')
@section('title', 'Class Fees')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.fees') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to fees">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">Class Fees</h2>
            <p class="text-sm text-slate-500">What each class pays. Monthly challans use these amounts. Leave a box empty or 0 if the class does not pay that fee.
                An optional fee can be turned off for a class here, and for single students under <a href="{{ route('admin.fees.optional') }}" class="text-primary font-bold hover:underline">Optional Fees</a>.</p>
        </div>
    </div>

    @if($campuses->count() > 1)
    <div class="flex gap-2 flex-wrap">
        @foreach($campuses as $option)
        <a href="{{ route('admin.fees.classes', ['campus_id' => $option->id]) }}"
           class="px-4 py-2 rounded-xl text-sm font-bold {{ $option->is($campus) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $option->name }}</a>
        @endforeach
    </div>
    @endif

    @if($errors->any())<p class="text-red-500 text-sm">{{ $errors->first() }}</p>@endif

    @if($feeTypes->isEmpty() || $gradeLevels->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">
        Add your <a class="text-primary font-bold" href="{{ route('admin.fee-types') }}">fee types</a> and grade levels first.
    </p>
    @else
    <form method="POST" action="{{ route('admin.fees.classes.update') }}" class="space-y-4">
        @csrf @method('PUT')
        <input type="hidden" name="campus_id" value="{{ $campus->id }}">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200">
                    <tr>
                        <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Class</th>
                        @foreach($feeTypes as $type)
                        <th class="text-left px-3 py-3.5 text-xs font-bold text-slate-500 uppercase">
                            {{ $type->name }}
                            @unless($type->is_mandatory)<span class="block normal-case font-medium">Optional</span>@endunless
                        </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($gradeLevels as $grade)
                    <tr>
                        <td class="px-5 py-3 font-bold text-slate-900 whitespace-nowrap">{{ $grade->name }}</td>
                        @foreach($feeTypes as $type)
                        @php $amount = old("amounts.{$grade->id}.{$type->id}", $amounts[$grade->id][$type->id] ?? ''); @endphp
                        <td class="px-3 py-3 whitespace-nowrap">
                            @unless($type->is_mandatory)
                            {{-- Not sent: an amount of 0 is what turns the fee off. --}}
                            <input type="checkbox" data-fee-switch="{{ (float) $type->default_amount ?: '' }}" @checked((float) $amount > 0) aria-label="{{ $type->name }} on for {{ $grade->name }}"
                                   title="Untick to turn it off for this class" class="mr-1 rounded border-slate-300 text-primary focus:ring-primary">
                            @endunless
                            <input type="number" min="0" step="0.01" name="amounts[{{ $grade->id }}][{{ $type->id }}]" aria-label="{{ $type->name }} for {{ $grade->name }}"
                                   value="{{ $amount }}"
                                   class="w-32 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save Class Fees</button>
    </form>
    @endif
</div>

<script>
document.querySelectorAll('[data-fee-switch]').forEach(box => {
    const amount = box.nextElementSibling;
    let last = Number(amount.value) > 0 ? amount.value : box.dataset.feeSwitch;
    box.addEventListener('change', () => {
        if (!box.checked && Number(amount.value) > 0) last = amount.value;
        amount.value = box.checked ? last : 0;
        if (box.checked) amount.focus();
    });
    amount.addEventListener('input', () => box.checked = Number(amount.value) > 0);
});
</script>
@endsection
