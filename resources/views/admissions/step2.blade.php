@extends('layouts.guest')
@section('title', 'Apply for Admission — Step 2')

@section('content')
<div class="space-y-6">
    <div class="text-center">
        <div class="size-16 bg-primary rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg shadow-primary/30">
            <span class="material-symbols-outlined text-white" style="font-size:32px">family_restroom</span>
        </div>
        <h1 class="text-2xl font-black text-slate-900">Parent / Guardian</h1>
        <p class="text-sm text-slate-500 mt-1">Step 2 of 3 — Guardian Information</p>
    </div>

    <div class="flex items-center gap-2">
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
        <div class="flex-1 h-2 bg-primary rounded-full"></div>
        <div class="flex-1 h-2 bg-slate-200 rounded-full"></div>
    </div>

    <form method="POST" action="{{ route('apply.step2.store') }}" class="space-y-5">
        @csrf

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Guardian First Name</label>
                <input type="text" name="guardian_first_name" value="{{ old('guardian_first_name') }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                       placeholder="First name" required>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Guardian Last Name</label>
                <input type="text" name="guardian_last_name" value="{{ old('guardian_last_name') }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                       placeholder="Last name" required>
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Relationship</label>
            <select name="guardian_relationship" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                <option value="parent">Parent</option>
                <option value="guardian">Guardian</option>
                <option value="grandparent">Grandparent</option>
                <option value="sibling">Sibling</option>
                <option value="other">Other</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Guardian Email</label>
            <input type="email" name="guardian_email" value="{{ old('guardian_email') }}"
                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                   placeholder="guardian@email.com" required>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Guardian Phone</label>
            <input type="tel" name="guardian_phone" value="{{ old('guardian_phone') }}"
                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                   placeholder="+1 234 567 8900">
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Home Address</label>
            <textarea name="address" rows="2"
                      class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                      placeholder="Street address, city, state, zip">{{ old('address') }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Previous School (optional)</label>
            <input type="text" name="previous_school" value="{{ old('previous_school') }}"
                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                   placeholder="Name of previous school">
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Additional Notes (optional)</label>
            <textarea name="notes" rows="2"
                      class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                      placeholder="Any relevant information...">{{ old('notes') }}</textarea>
        </div>

        <div class="flex gap-3">
            <a href="{{ route('apply') }}"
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
