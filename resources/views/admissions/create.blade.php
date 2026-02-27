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

    <form method="POST" action="{{ route('apply.step1.store') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="institution_id" value="{{ request('institution_id', $institutions->first()?->id) }}">

        {{-- Institution --}}
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Institution</label>
            <select name="institution_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary focus:border-primary outline-none">
                @foreach($institutions as $inst)
                <option value="{{ $inst->id }}" {{ old('institution_id', session('admission.institution_id')) == $inst->id ? 'selected' : '' }}>{{ $inst->name }}</option>
                @endforeach
            </select>
        </div>

        {{-- Name row --}}
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">First Name</label>
                <input type="text" name="first_name" value="{{ old('first_name') }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary focus:border-primary outline-none @error('first_name') border-red-400 @enderror"
                       placeholder="First name" required>
                @error('first_name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Last Name</label>
                <input type="text" name="last_name" value="{{ old('last_name') }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary focus:border-primary outline-none @error('last_name') border-red-400 @enderror"
                       placeholder="Last name" required>
                @error('last_name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Email --}}
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Email Address</label>
            <input type="email" name="email" value="{{ old('email') }}"
                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary focus:border-primary outline-none @error('email') border-red-400 @enderror"
                   placeholder="you@email.com" required>
            @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>

        {{-- Phone & DOB --}}
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Phone</label>
                <input type="tel" name="phone" value="{{ old('phone') }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                       placeholder="+1 234 567 8900">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Date of Birth</label>
                <input type="date" name="date_of_birth" value="{{ old('date_of_birth') }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>
        </div>

        {{-- Gender & Grade --}}
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Gender</label>
                <select name="gender" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                    <option value="">Select...</option>
                    <option value="male" {{ old('gender')=='male'?'selected':'' }}>Male</option>
                    <option value="female" {{ old('gender')=='female'?'selected':'' }}>Female</option>
                    <option value="other" {{ old('gender')=='other'?'selected':'' }}>Other</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Applying for Grade</label>
                <select name="grade_level_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                    <option value="">Select grade...</option>
                    @foreach($gradeLevels as $grade)
                    <option value="{{ $grade->id }}" {{ old('grade_level_id') == $grade->id ? 'selected' : '' }}>{{ $grade->name }}</option>
                    @endforeach
                </select>
            </div>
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
