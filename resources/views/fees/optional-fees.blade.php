@extends('layouts.app')
@section('title', 'Optional Fees')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.fees') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to fees">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">Optional Fees</h2>
            <p class="text-sm text-slate-500">Tick who pays each optional fee, such as transport. Without a tick the fee is off and the student pays nothing for it.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.fees.optional') }}" class="flex flex-wrap items-end gap-3">
        @if($campuses->count() > 1)
        <x-field name="campus_id" label="Campus" :options="$campuses->pluck('name', 'id')" :value="$campus->id" class="pr-10" onchange="this.form.submit()" />
        @endif
        <x-field name="grade_level_id" label="Class" :options="$grades->pluck('name', 'id')" :value="$grade?->id" class="pr-10" onchange="this.form.submit()" />
        <noscript><button type="submit" class="px-5 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold">Show</button></noscript>
    </form>

    @if($errors->any())<p class="text-red-500 text-sm">{{ $errors->first() }}</p>@endif

    @if($fees->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">
        No fee is optional yet. Add one, or set a fee to Optional, under <a class="text-primary font-bold" href="{{ route('admin.fee-types') }}">Fee Types</a>.
    </p>
    @elseif($students->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">This class has no active students.</p>
    @else
    <form method="POST" action="{{ route('admin.fees.optional.update') }}" class="space-y-4">
        @csrf @method('PUT')
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200">
                    <tr class="align-top">
                        <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Student</th>
                        @foreach($fees as $fee)
                        <th class="text-left px-3 py-3.5 text-xs font-bold text-slate-500 uppercase">
                            {{ $fee->name }}
                            <span class="block normal-case font-medium">
                                @if($amounts->has($fee->id)) @money($amounts[$fee->id])
                                @else <a href="{{ route('admin.fees.classes', ['campus_id' => $campus->id]) }}" class="text-amber-700 hover:underline">Off for this class</a>
                                @endif
                            </span>
                            <label class="flex items-center gap-2 mt-1 normal-case font-medium">
                                <input type="checkbox" data-all="{{ $fee->id }}" class="rounded border-slate-300 text-primary focus:ring-primary"> Everyone
                            </label>
                        </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($students as $student)
                    <tr>
                        <td class="px-5 py-3">
                            <input type="hidden" name="student_ids[{{ $loop->index }}]" value="{{ $student->id }}">
                            <a href="{{ route('fees.student', $student) }}" class="font-bold text-slate-900 hover:text-primary">{{ $student->name }}</a>
                            <span class="block text-xs text-slate-500">{{ $student->student_id }}</span>
                        </td>
                        @foreach($fees as $fee)
                        <td class="px-3 py-3">
                            <input type="checkbox" name="fees[{{ $student->id }}][{{ $loop->index }}]" value="{{ $fee->id }}" data-fee="{{ $fee->id }}" aria-label="{{ $student->name }} pays {{ $fee->name }}"
                                   @checked($student->optionalFees->contains($fee)) class="rounded border-slate-300 text-primary focus:ring-primary">
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="max-w-xs">
            <x-field name="update_from" label="Also change unpaid bills from" type="month" :value="today()->format('Y-m')" />
            <p class="text-xs text-slate-500 mt-1">Leave it empty to change new bills only. Bills with a payment never change.</p>
        </div>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save Optional Fees</button>
    </form>
    @endif
</div>

<script>
document.querySelectorAll('[data-all]').forEach(all => {
    const boxes = [...document.querySelectorAll(`[data-fee="${all.dataset.all}"]`)];
    const show  = () => all.checked = boxes.every(box => box.checked);
    all.addEventListener('change', () => boxes.forEach(box => box.checked = all.checked));
    boxes.forEach(box => box.addEventListener('change', show));
    show();
});
</script>
@endsection
