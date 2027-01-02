@extends('layouts.app')
@section('title', 'Monthly Challans')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.fees') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to fees">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">Monthly Challans</h2>
            <p class="text-sm text-slate-500">One challan for every active student, from the <a href="{{ route('admin.fees.classes') }}" class="text-primary font-bold">class fees</a>. Students who already have one for the month are skipped.</p>
        </div>
    </div>

    @if(!auth()->user()->campus_id)
    <form method="POST" action="{{ route('admin.fees.challans.automatic') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf @method('PUT')
        <div>
            <h3 class="font-bold text-slate-900">Collect Fees Month by Month</h3>
            <p class="text-sm text-slate-500">
                @if($school->next_challans_on)
                On. The challans for {{ $school->next_challans_on->format('F Y') }} will be created on {{ $school->next_challans_on->format('M d, Y') }}, in every campus and class.
                @else
                Off. Turn this on to have every student's challan created each month without anyone doing it by hand.
                @endif
            </p>
        </div>
        <div class="grid sm:grid-cols-3 gap-4">
            <x-field name="automatic" label="Create challans" :options="['0' => 'By hand', '1' => 'Automatically every month']" :value="$school->next_challans_on ? '1' : '0'" required />
            <x-field name="challan_day" label="Day of the month (1 to 28)" type="number" min="1" max="28" :value="$school->next_challans_on?->day ?? 1" required />
            <x-field name="challan_due_days" label="Days families have to pay" type="number" min="1" max="60" :value="$school->challan_due_days" required />
        </div>
        @php $monthly = $feeTypes->where('frequency', 'monthly'); @endphp
        <p class="text-xs {{ $monthly->isEmpty() ? 'text-red-600' : 'text-slate-500' }}">
            {{ $monthly->isEmpty() ? 'No fee is set to Monthly yet, so there is nothing to bill.' : 'Includes the monthly fees: ' . $monthly->pluck('name')->join(', ') . '.' }}
            Change how often a fee is charged under <a href="{{ route('admin.fee-types') }}" class="text-primary font-bold">Fee Types</a>.
        </p>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save</button>
    </form>
    @endif

    <form method="POST" action="{{ route('admin.fees.challans.store') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf
        <h3 class="font-bold text-slate-900">Create One Month by Hand</h3>
        <div class="grid sm:grid-cols-3 gap-4">
            <x-campus-field :campuses="$campuses" />
            <x-field name="month" label="Month" type="month" :value="today()->format('Y-m')" required />
            <x-field name="due_date" label="Due date" type="date" :min="today()->toDateString()" :value="today()->addDays(10)->toDateString()" required />
        </div>
        <fieldset>
            <legend class="text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Fees to include</legend>
            <div class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach($feeTypes as $type)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="fee_type_ids[]" value="{{ $type->id }}" @checked(in_array($type->id, old('fee_type_ids', $feeTypes->where('frequency', 'monthly')->modelKeys()))) class="rounded border-slate-300 text-primary focus:ring-primary">
                    {{ $type->name }}
                </label>
                @endforeach
            </div>
            <p class="text-xs text-slate-500 mt-1.5">Optional fees are added only for the students who have them turned on under <a href="{{ route('admin.fees.optional') }}" class="text-primary font-bold">Optional Fees</a>.</p>
            @error('fee_type_ids')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </fieldset>
        <fieldset>
            <legend class="text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Classes</legend>
            <div class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach($gradeLevels as $grade)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="grade_level_ids[]" value="{{ $grade->id }}" @checked(in_array($grade->id, old('grade_level_ids', $gradeLevels->modelKeys()))) class="rounded border-slate-300 text-primary focus:ring-primary">
                    {{ $grade->name }}
                </label>
                @endforeach
            </div>
            @error('grade_level_ids')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </fieldset>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Create Challans</button>
    </form>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr>
                    <th class="px-5 py-3.5">Month</th>
                    <th class="px-5 py-3.5">Campus</th>
                    <th class="px-5 py-3.5 text-right">Challans</th>
                    <th class="px-5 py-3.5 text-right">Paid</th>
                    <th class="px-5 py-3.5 text-right">Billed</th>
                    <th class="px-5 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($runs as $run)
                @php $key = ['campus_id' => $run->campus_id, 'month' => $run->billing_month->format('Y-m')]; @endphp
                <tr>
                    <td class="px-5 py-4 font-bold text-slate-900">{{ $run->billing_month->format('F Y') }}</td>
                    <td class="px-5 py-4 text-slate-600">{{ $run->campus?->name }}</td>
                    <td class="px-5 py-4 text-right">{{ $run->challans }}</td>
                    <td class="px-5 py-4 text-right">{{ $run->paid }}</td>
                    <td class="px-5 py-4 text-right font-bold">@money($run->billed)</td>
                    <td class="px-5 py-4">
                        <div class="flex items-center justify-end gap-3">
                            <form method="GET" action="{{ route('admin.fees.challans.print') }}" target="_blank" class="flex gap-2">
                                <input type="hidden" name="campus_id" value="{{ $key['campus_id'] }}">
                                <input type="hidden" name="month" value="{{ $key['month'] }}">
                                <select name="grade_level_id" aria-label="Class to print" class="bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
                                    <option value="">All classes</option>
                                    @foreach($gradeLevels as $grade)<option value="{{ $grade->id }}">{{ $grade->name }}</option>@endforeach
                                </select>
                                <button type="submit" class="text-xs text-primary font-bold hover:underline whitespace-nowrap">Print Unpaid</button>
                            </form>
                            <form method="POST" action="{{ route('admin.fees.challans.destroy') }}" onsubmit="return confirm('Delete every challan of this month that has no payment?')">
                                @csrf @method('DELETE')
                                <input type="hidden" name="campus_id" value="{{ $key['campus_id'] }}">
                                <input type="hidden" name="month" value="{{ $key['month'] }}">
                                <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-10 text-slate-400">No monthly challans yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
