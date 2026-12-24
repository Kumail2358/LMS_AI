@extends('layouts.guest')
@section('title', 'Apply for Admission — Step 2')

@section('content')
<div class="space-y-6">
    <div class="text-center">
        <div class="size-16 bg-primary rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg shadow-primary/30">
            <span class="material-symbols-outlined text-white" style="font-size:32px">family_restroom</span>
        </div>
        <h1 class="text-2xl font-black text-slate-900">School and Guardian</h1>
        <p class="text-sm text-slate-500 mt-1">Step 2 of 3 — Grade and Guardian Information</p>
    </div>

    <div class="flex items-center gap-2">
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
        <div class="flex-1 h-2 bg-slate-200 rounded-full"></div>
    </div>

    <form method="POST" action="{{ route('admissions.step2.post', $admission) }}" class="space-y-5">
        @csrf
        @if($campuses->count() > 1)
        <x-field name="campus_id" label="Campus" placeholder="Select campus..." :options="$campuses->pluck('name', 'id')" :value="$admission->campus_id" required />
        @else
        <input type="hidden" name="campus_id" value="{{ $campuses->first()?->id }}">
        @endif
        <div class="grid grid-cols-2 gap-4">
            <x-field name="grade_level_id" label="Applying for grade" placeholder="Select grade..." :options="$gradeLevels->pluck('name', 'id')" :value="$admission->grade_level_id" required />
            <x-field name="academic_year_id" label="Academic year" :options="$academicYears->pluck('name', 'id')" :value="$admission->academic_year_id ?? $academicYears->firstWhere('is_current', true)?->id" required />
        </div>
        <x-field name="previous_school" label="Previous school (optional)" :value="$admission->previous_school" />
        <x-field name="guardian_name" label="Guardian's full name" :value="$admission->guardian_name" required />
        <div class="grid grid-cols-2 gap-4">
            <x-field name="guardian_relation" label="Relation" :options="['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian', 'other' => 'Other']" :value="$admission->guardian_relation" required />
            <x-field name="guardian_phone" label="Guardian's phone" type="tel" :value="$admission->guardian_phone" placeholder="0300 1234567" required />
        </div>
        <x-field name="guardian_email" label="Guardian's email" type="email" :value="$admission->guardian_email" placeholder="Needed for a parent account" />
        <x-field name="address" label="Home address" :value="$admission->address" />

        <div class="flex gap-3">
            <a href="{{ route('admissions.apply') }}"
               class="flex-1 py-3.5 border border-primary text-primary rounded-xl font-bold text-sm text-center hover:bg-primary/5 transition-colors">
                Back
            </a>
            <button type="submit"
                    class="flex-1 bg-primary text-white rounded-xl py-3.5 font-bold text-sm shadow-lg shadow-primary/30 hover:bg-primary-light transition-colors flex items-center justify-center gap-2">
                Continue — Step 3
                <span class="material-symbols-outlined" style="font-size:18px">arrow_forward</span>
            </button>
        </div>
    </form>
</div>
@endsection
