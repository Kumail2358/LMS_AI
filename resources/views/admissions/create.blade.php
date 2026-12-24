@extends('layouts.guest')
@section('title', 'Apply for Admission — Step 1')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="text-center">
        <div class="size-16 bg-primary rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg shadow-primary/30">
            <span class="material-symbols-outlined text-white" style="font-size:32px">school</span>
        </div>
        <h1 class="text-2xl font-black text-slate-900">Start Your Application</h1>
        <p class="text-sm text-slate-500 mt-1">Step 1 of 3 — Personal Information</p>
    </div>

    {{-- Progress --}}
    <div class="flex items-center gap-2">
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
        <div class="flex-1 h-2 bg-slate-200 rounded-full"></div>
        <div class="flex-1 h-2 bg-slate-200 rounded-full"></div>
    </div>

    <form method="POST" action="{{ route('admissions.step1') }}" class="space-y-5">
        @csrf
        <x-field name="institution_id" label="School" :options="$institutions->pluck('name', 'id')" :value="$admission?->institution_id ?? request('institution')" required />
        <x-field name="full_name" label="Student's full name" :value="$admission?->full_name" required />
        <x-field name="email" label="Student's email" type="email" :value="$admission?->email" placeholder="you@email.com" required />
        <div class="grid grid-cols-2 gap-4">
            <x-field name="phone" label="Phone" type="tel" :value="$admission?->phone" placeholder="0300 1234567" />
            <x-field name="date_of_birth" label="Date of birth" type="date" :value="$admission?->date_of_birth?->toDateString()" />
            <x-field name="gender" label="Gender" placeholder="Select..." :options="['male' => 'Male', 'female' => 'Female', 'other' => 'Other']" :value="$admission?->gender" />
            <x-field name="nationality" label="Nationality" :value="$admission?->nationality" />
        </div>

        <button type="submit"
                class="w-full bg-primary text-white rounded-xl py-3.5 font-bold text-sm shadow-lg shadow-primary/30 hover:bg-primary-light transition-colors flex items-center justify-center gap-2">
            Continue — Step 2
            <span class="material-symbols-outlined" style="font-size:18px">arrow_forward</span>
        </button>
    </form>

    <p class="text-center text-sm text-slate-500">Already have an account?
        <a href="{{ route('login') }}" class="text-primary font-bold hover:underline">Sign In</a>
    </p>
</div>
@endsection
