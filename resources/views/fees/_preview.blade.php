{{-- What the student's monthly challan comes to with the arrangement and scholarships saved now, or why there is none. --}}
<div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-2 text-sm">
    <h3 class="font-bold text-slate-900 text-base">Monthly Challan as Saved Now</h3>
    @if(!$student->grade_level_id)
    <p class="text-amber-700">{{ $student->name }} has no class, so no monthly challan can be made.
        @can('students.manage')<a href="{{ route('admin.students.edit', $student) }}" class="text-primary font-bold hover:underline">Choose the class</a>@endcan</p>
    @elseif($preview['fees']->isEmpty())
    <p class="text-amber-700">{{ $student->gradeLevel->name }} has no monthly fee yet, so there is nothing to put on a monthly challan.
        Set its amount in <a href="{{ route('admin.fees.classes', ['campus_id' => $student->campus_id]) }}" class="text-primary font-bold hover:underline">Class Fees</a>,
        and check that the fee is set to Monthly in <a href="{{ route('admin.fee-types') }}" class="text-primary font-bold hover:underline">Fee Types</a>.</p>
    @else
    @foreach($preview['fees'] as $fee)
    <div class="flex justify-between gap-3"><span>{{ $fee->feeType->name }}</span><span>@money($fee->amount)</span></div>
    @endforeach
    @foreach($preview['discounts'] as $line)
    <div class="flex justify-between gap-3 text-emerald-600"><span>{{ $line['name'] }}</span><span>-@money($line['amount'])</span></div>
    @endforeach
    <div class="flex justify-between gap-3 pt-2 border-t border-slate-100 font-black text-slate-900"><span>To pay each month</span><span>@money($preview['net'])</span></div>
    @endif
</div>
