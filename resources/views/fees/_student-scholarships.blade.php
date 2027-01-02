{{-- The student's scholarships. The office can also give and remove them. --}}
<div id="scholarships" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
    <div class="flex items-center justify-between gap-3">
        <h3 class="font-bold text-slate-900">Scholarships</h3>
        @can('fees.manage')<a href="{{ route('admin.fees.scholarships') }}" class="text-xs text-primary font-bold hover:underline">All scholarships</a>@endcan
    </div>
    @forelse($scholarships as $scholarship)
    <div class="flex items-center gap-3 text-sm border-b border-slate-100 pb-3">
        <div class="flex-1">
            <p class="font-bold text-slate-900">{{ $scholarship->name }}</p>
            <p class="text-xs text-slate-500">Off {{ $scholarship->scope }}. {{ $scholarship->pivot->period }}{{ $scholarship->is_active ? '' : ', turned off now' }}</p>
        </div>
        <span class="font-bold text-emerald-700 whitespace-nowrap">@include('fees._scholarship-value')</span>
        @can('fees.manage')
        <form method="POST" action="{{ route('admin.fees.scholarships.remove', [$scholarship, $student]) }}">
            @csrf @method('DELETE')
            <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Remove</button>
        </form>
        @endcan
    </div>
    @empty
    <p class="text-sm text-slate-400">No scholarships.</p>
    @endforelse

    @can('fees.manage')
    @if($availableScholarships->isNotEmpty())
    <form method="POST" action="{{ route('admin.fees.scholarships.give') }}" class="space-y-3">
        <div class="grid sm:grid-cols-3 gap-4 items-start">
            @csrf
            <input type="hidden" name="student_ids[0]" value="{{ $student->id }}">
            <x-field name="scholarship_id" label="Give a scholarship" placeholder="Choose one" :options="$availableScholarships->pluck('name', 'id')" required />
            @include('fees._scholarship-months')
        </div>
        <p class="text-xs text-slate-500">Leave the last month empty for no end.</p>
        @include('fees._scholarship-update')
        <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Give Scholarship</button>
    </form>
    @elseif($scholarships->isEmpty())
    <p class="text-sm text-slate-500">Add one under All scholarships first.</p>
    @endif
    @endcan
</div>
