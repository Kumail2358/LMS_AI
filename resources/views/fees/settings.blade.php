@extends('layouts.app')
@section('title', 'Late Fines and Challan Note')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.fees') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to fees">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">Late Fines and Challan Note</h2>
    </div>

    <form method="POST" action="{{ route('admin.fees.settings.update') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf @method('PUT')
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="late_fine_type" label="Late fine" :options="['none' => 'No late fine', 'fixed' => 'One fixed amount', 'per_day' => 'An amount for each day late']" :value="$school->late_fine_type" required />
            <x-field name="late_fine_amount" label="Amount ({{ $school->currency }})" type="number" min="0" step="0.01" :value="$school->late_fine_amount" />
            <x-field name="late_fine_grace_days" label="Days allowed after the due date" type="number" min="0" max="365" :value="$school->late_fine_grace_days" />
            <x-field name="late_fine_max" label="Most a daily fine can reach" type="number" min="0" step="0.01" :value="$school->late_fine_max" placeholder="No limit" />
        </div>
        <p class="text-xs text-slate-500">
            @if($school->late_fine_from)
            Fines apply to bills due on or after {{ $school->late_fine_from->format('M d, Y') }}, and are updated every night.
            @else
            Bills that were due before you turn fines on are not fined.
            @endif
        </p>
        <div>
            <label for="field-challan_note" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Note printed on every challan</label>
            <textarea id="field-challan_note" name="challan_note" rows="4" placeholder="Bank name, account title and account number"
                      class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old('challan_note', $school->challan_note) }}</textarea>
            @error('challan_note')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save Settings</button>
    </form>

    @if($school->late_fine_type !== 'none')
    <form method="POST" action="{{ route('admin.fees.late-fines.apply') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-center justify-between gap-4 flex-wrap">
        @csrf
        <p class="text-sm text-slate-600">Update late fines now instead of waiting for tonight.</p>
        <button type="submit" class="px-5 py-2.5 border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Update Late Fines</button>
    </form>
    @endif
</div>
@endsection
