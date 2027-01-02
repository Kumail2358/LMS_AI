@extends('layouts.app')
@section('title', $scholarship->name)

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.fees.scholarships') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to scholarships">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $scholarship->name }}</h2>
            <p class="text-sm text-slate-500">@include('fees._scholarship-value') off {{ $scholarship->scope }} each month{{ $scholarship->is_active ? '' : ', turned off now' }}</p>
        </div>
    </div>

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
                <h3 class="font-bold text-slate-900 px-5 py-4 border-b border-slate-100">Students with this scholarship ({{ $holders->count() }})</h3>
                <div class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
                    @forelse($holders as $student)
                    <div class="flex items-center gap-3 px-5 py-3 text-sm">
                        <div class="flex-1 min-w-0">
                            <a href="{{ route('fees.student', $student) }}" class="font-bold text-slate-900 hover:text-primary">{{ $student->name }}</a>
                            <p class="text-xs text-slate-500">{{ $student->student_id }}{{ $student->gradeLevel ? ' • '.$student->gradeLevel->name : '' }} • {{ $student->pivot->period }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.fees.scholarships.remove', [$scholarship, $student]) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Remove</button>
                        </form>
                    </div>
                    @empty
                    <p class="text-sm text-slate-400 text-center py-8">Nobody has it yet.</p>
                    @endforelse
                </div>
            </div>

            @if(!auth()->user()->campus_id)
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
                <form method="POST" action="{{ route('admin.fees.scholarships.update', $scholarship) }}" class="space-y-4">
                    <h3 class="font-bold text-slate-900">@csrf @method('PUT') Edit Scholarship</h3>
                    @include('fees._scholarship-fields')
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="is_active" value="1" @checked($scholarship->is_active) class="rounded border-slate-300 text-primary focus:ring-primary">
                        Active. Untick to stop it for every student.
                    </label>
                    <div>
                        <x-field name="update_from" label="Also change unpaid bills from" type="month" :value="today()->format('Y-m')" />
                        <p class="text-xs text-slate-500 mt-1">For every student with this scholarship. Leave it empty to change new bills only. Bills with a payment never change.</p>
                    </div>
                    <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save</button>
                </form>
                @if($holders->isEmpty())
                <form method="POST" action="{{ route('admin.fees.scholarships.destroy', $scholarship) }}" onsubmit="return confirm('Delete this scholarship?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete Scholarship</button>
                </form>
                @endif
            </div>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.fees.scholarships.give') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div>
                @csrf
                <input type="hidden" name="scholarship_id" value="{{ $scholarship->id }}">
                <h3 class="font-bold text-slate-900">Give to Students</h3>
                <p class="text-xs text-slate-500">To change the months of a student who already has it, give it again. Leave the last month empty for no end.</p>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                @include('fees._scholarship-months')
            </div>
            <input type="search" id="student-search" aria-label="Find a student" placeholder="Find by name, admission number or class" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <x-student-picker :students="$students" />
            @include('fees._scholarship-update')
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Give Scholarship</button>
        </form>
    </div>
</div>

<script>
document.getElementById('student-search').addEventListener('input', event => {
    const wanted = event.target.value.trim().toLowerCase();
    // A ticked student stays in view, so nobody is given a scholarship unseen.
    document.querySelectorAll('[data-student-grade]').forEach(row => row.classList.toggle('hidden',
        !row.textContent.toLowerCase().includes(wanted) && !row.querySelector('input').checked));
});
</script>
@endsection
