@extends('layouts.app')
@section('title', 'Add Admission Request')

@section('content')
<div class="max-w-3xl space-y-6">
    <div>
        <a href="{{ route('admin.admissions') }}" class="text-xs text-primary font-bold hover:underline">Back to admissions</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">Add Admission Request</h2>
        <p class="text-sm text-slate-500">For a family that visits or phones the school. The request joins the list for review.</p>
    </div>

    <form method="POST" action="{{ route('admin.admissions.store') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
            <h3 class="font-bold text-slate-900">Student</h3>
            <x-field name="full_name" label="Full name" required />
            <div class="grid sm:grid-cols-2 gap-4">
                @if($campuses->count() > 1)
                <x-field name="campus_id" label="Campus" placeholder="Select campus..." :options="$campuses->pluck('name', 'id')" required />
                @else
                <input type="hidden" name="campus_id" value="{{ $campuses->first()?->id }}">
                @endif
                <x-field name="grade_level_id" label="Applying for grade" placeholder="Select grade..." :options="$gradeLevels->pluck('name', 'id')" required />
                <x-field name="academic_year_id" label="Academic year" :options="$academicYears->pluck('name', 'id')" :value="$academicYears->firstWhere('is_current', true)?->id" required />
                <x-field name="date_of_birth" label="Date of birth" type="date" />
                <x-field name="gender" label="Gender" placeholder="Not set" :options="['male' => 'Male', 'female' => 'Female', 'other' => 'Other']" />
                <x-field name="nationality" label="Nationality" />
                <x-field name="email" label="Student's email" type="email" placeholder="Needed to sign in" />
                <x-field name="phone" label="Student's phone" type="tel" />
            </div>
            <x-field name="previous_school" label="Previous school" />
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
            <h3 class="font-bold text-slate-900">Parent or Guardian</h3>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field name="guardian_name" label="Full name" required />
                <x-field name="guardian_relation" label="Relation" :options="['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian', 'other' => 'Other']" required />
                <x-field name="guardian_phone" label="Phone" type="tel" placeholder="0300 1234567" required />
                <x-field name="guardian_email" label="Email" type="email" placeholder="Needed to sign in" />
            </div>
            <x-field name="address" label="Home address" />
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
            <div>
                <h3 class="font-bold text-slate-900">Documents</h3>
                <p class="text-xs text-slate-500 mt-1">Optional. PDF, JPG or PNG, up to 5MB each.</p>
            </div>
            @foreach(['birth_certificate' => 'Birth certificate', 'previous_report_card' => 'Previous report card', 'vaccination_record' => 'Vaccination or health record'] as $type => $label)
            <x-field name="documents[{{ $type }}]" :label="$label" type="file" accept=".pdf,.jpg,.jpeg,.png" />
            @endforeach
        </div>

        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Add Request</button>
    </form>
</div>
@endsection
