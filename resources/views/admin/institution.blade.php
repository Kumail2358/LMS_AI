@extends('layouts.app')
@section('title', 'Institution Settings')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <h2 class="text-xl font-black text-slate-900">Institution Settings</h2>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <p class="font-bold text-slate-900">{{ \App\Models\Institution::PLANS[$institution->plan] }} plan</p>
        <p class="text-sm text-slate-500">{{ $institution->billableStudentCount() }} active student(s) count towards your bill. Contact OmniEdu to change plan.</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <form method="POST" action="{{ route('admin.institution.update') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Institution Name *</label>
                    <input type="text" name="name" value="{{ old('name', $institution->name) }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('name') border-red-400 @enderror"
                           required>
                    @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Institution Code *</label>
                    <input type="text" name="code" value="{{ old('code', $institution->code) }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none uppercase"
                           required placeholder="e.g. DEMO01">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Address</label>
                <input type="text" name="address" value="{{ old('address', $institution->address) }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                       placeholder="School physical address">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Phone</label>
                    <input type="tel" name="phone" value="{{ old('phone', $institution->phone) }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Email</label>
                    <input type="email" name="email" value="{{ old('email', $institution->email) }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Website</label>
                <input type="url" name="website" value="{{ old('website', $institution->website) }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                       placeholder="https://yourschool.edu">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <x-field name="currency" label="Currency code" maxlength="3" :value="$institution->currency" required />
                <x-field name="timezone" label="Time zone" :value="$institution->timezone" required />
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Logo</label>
                @if($institution->logo)
                <img src="{{ asset('storage/' . $institution->logo) }}" alt="Current logo" class="h-16 rounded-lg mb-2 object-contain border border-slate-200">
                @endif
                <label class="block border-2 border-dashed border-slate-200 rounded-xl p-4 cursor-pointer hover:border-primary transition-colors">
                    <input type="file" name="logo" class="hidden" accept="image/*">
                    <div class="flex items-center justify-center gap-2 text-slate-500">
                        <span class="material-symbols-outlined">upload</span>
                        <span class="text-sm">Upload new logo (PNG/JPG)</span>
                    </div>
                </label>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:18px">save</span> Save Settings
                </button>
            </div>
        </form>
    </div>

    @can('feature', 'ai-reports')
    <div id="ai" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        <div>
            <h3 class="font-bold text-slate-900">AI limit</h3>
            <p class="text-sm text-slate-500">How much AI your school can use in a month. When the limit is reached, AI pauses until the next month. <a href="{{ route('admin.ai-usage') }}" class="text-primary font-bold hover:underline">See AI usage</a></p>
        </div>
        <form method="POST" action="{{ route('admin.institution.ai') }}">
            <div class="flex items-end gap-3 flex-wrap">
                @csrf @method('PUT')
                <x-field name="ai_rupees_per_student" label="Rupees per student a month" type="number" step="0.01" min="0" :max="$institution->aiMaxRupeesPerStudent()" :value="$institution->aiRupeesPerStudent()" required />
                <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Save Limit</button>
            </div>
            <p class="text-xs text-slate-500 mt-2">From 0 to {{ $institution->aiMaxRupeesPerStudent() }}. 0 turns AI off. Now about Rs. {{ number_format($institution->aiLimit() * config('ai.rupees_per_dollar')) }} a month for the whole school.</p>
        </form>
    </div>
    @endcan
</div>
@endsection
