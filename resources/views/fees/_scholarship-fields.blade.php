<x-field name="name" label="Name" maxlength="100" placeholder="e.g. Merit Scholarship" :value="$scholarship?->name" required />
<x-field name="kind" label="Type" :options="\App\Models\Scholarship::KINDS" :value="$scholarship?->kind" required />
<x-field name="value" label="Percentage or amount" type="number" min="0.01" step="0.01" placeholder="e.g. 25 or 1000" :value="$scholarship?->value" required />
<x-field name="description" label="Description" maxlength="500" :value="$scholarship?->description" />

@php
// A new one starts on tuition alone, if the school has marked a fee as tuition.
$chosenFees = old('fee_type_ids', $scholarship ? $scholarship->feeTypes->modelKeys() : $feeTypes->where('is_tuition', true)->modelKeys());
$takesFrom  = old('takes_from', $chosenFees ? 'chosen' : 'all');
@endphp
<fieldset class="space-y-2">
    <legend class="text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Takes from</legend>
    <label class="flex items-center gap-2 text-sm">
        <input type="radio" name="takes_from" value="chosen" @checked($takesFrom === 'chosen') class="border-slate-300 text-primary focus:ring-primary">
        Only these fees
    </label>
    <div class="pl-6 space-y-1">
        @foreach($feeTypes as $type)
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="fee_type_ids[]" value="{{ $type->id }}" @checked(in_array($type->id, $chosenFees)) class="rounded border-slate-300 text-primary focus:ring-primary"
                   onchange="if (this.checked) this.form.elements.takes_from.value = 'chosen'">
            {{ $type->name }}
        </label>
        @endforeach
    </div>
    <label class="flex items-center gap-2 text-sm">
        <input type="radio" name="takes_from" value="all" @checked($takesFrom === 'all') class="border-slate-300 text-primary focus:ring-primary">
        The whole bill
    </label>
    @error('fee_type_ids')<p class="text-red-500 text-xs">{{ $message }}</p>@enderror
</fieldset>
