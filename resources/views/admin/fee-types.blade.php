@extends('layouts.app')
@section('title', 'Fee Types')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">Fee Types</h2>
        <p class="text-sm text-slate-500">The parts a fee is made of. The monthly ones make up the monthly challan. Set what each class pays under
            <a href="{{ route('admin.fees.classes') }}" class="text-primary font-bold hover:underline">Class Fees</a>, and who pays the optional ones under
            <a href="{{ route('admin.fees.optional') }}" class="text-primary font-bold hover:underline">Optional Fees</a>.</p>
    </div>

    @if($usual)
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="text-slate-500">Add a usual monthly fee:</span>
        @foreach($usual as $fee)
        <form method="POST" action="{{ route('admin.fee-types.store') }}">
            @csrf
            @foreach(['name' => $fee['name'], 'is_mandatory' => (int) $fee['is_mandatory'], 'is_tuition' => (int) $fee['is_tuition'], 'frequency' => 'monthly', 'default_amount' => 0] as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <button type="submit" class="px-4 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-700 hover:border-primary hover:text-primary transition-colors">+ {{ $fee['name'] }}{{ $fee['is_mandatory'] ? '' : ' (optional)' }}</button>
        </form>
        @endforeach
    </div>
    @endif

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Add form --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Fee Type</h3>
            <form method="POST" action="{{ route('admin.fee-types.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Fee Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('name') border-red-400 @enderror"
                           placeholder="e.g. Tuition Fee, Library Fee" required>
                    @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Amount *</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 font-bold">{{ auth()->user()->institution->currency }}</span>
                        <input type="number" name="default_amount" value="{{ old('default_amount') }}" min="0" step="0.01"
                               class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-12 pr-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('default_amount') border-red-400 @enderror"
                               placeholder="0.00" required>
                    </div>
                    @error('default_amount')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Frequency</label>
                    <select name="frequency" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        @foreach(['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'semester' => 'Per semester', 'annually' => 'Yearly', 'once' => 'One time'] as $f => $frequencyLabel)
                        <option value="{{ $f }}" {{ old('frequency') == $f ? 'selected' : '' }}>{{ $frequencyLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Description</label>
                    <textarea name="description" rows="2"
                              class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                              placeholder="Fee details...">{{ old('description') }}</textarea>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_mandatory" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary">
                    <span class="text-sm font-medium text-slate-700">Mandatory fee</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_tuition" value="1" @checked(old('is_tuition')) class="rounded border-slate-300 text-primary focus:ring-primary">
                    <span class="text-sm font-medium text-slate-700">Tuition (half fee students pay less of this fee)</span>
                </label>
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
                    Add Fee Type
                </button>
            </form>
        </div>

        {{-- Fee types list --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">
                All Fee Types ({{ $feeTypes->count() }})
            </div>
            @forelse($feeTypes as $ft)
            <div class="flex flex-wrap items-center gap-y-3 px-5 py-4 border-b border-slate-50 last:border-b-0">
                <div class="size-9 rounded-lg bg-primary/10 flex items-center justify-center mr-3 flex-shrink-0">
                    <span class="material-symbols-outlined text-primary" style="font-size:16px">payments</span>
                </div>
                <div class="flex-1">
                    <div class="flex items-center gap-2">
                        <p class="font-bold text-slate-900">{{ $ft->name }}</p>
                        @if($ft->is_mandatory)
                        <span class="text-[10px] font-black px-1.5 py-0.5 bg-primary/10 text-primary rounded uppercase">Mandatory</span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-500">@money($ft->default_amount) • {{ $ft->frequency === 'once' ? 'One time' : ucfirst($ft->frequency) }}</p>
                </div>
                <form method="POST" action="{{ route('admin.fee-types.update', $ft) }}" class="w-full pl-12 flex flex-wrap items-center gap-2">
                    @csrf @method('PUT')
                    <select name="frequency" aria-label="How often {{ $ft->name }} is charged" class="bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
                        @foreach(['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'semester' => 'Per semester', 'annually' => 'Yearly', 'once' => 'One time'] as $f => $frequencyLabel)
                        <option value="{{ $f }}" @selected($ft->frequency === $f)>{{ $frequencyLabel }}</option>
                        @endforeach
                    </select>
                    <select name="is_mandatory" aria-label="Who pays {{ $ft->name }}" class="bg-slate-50 border border-slate-200 rounded-lg pl-2 pr-8 py-1.5 text-xs">
                        <option value="1" @selected($ft->is_mandatory)>Everyone pays</option>
                        <option value="0" @selected(!$ft->is_mandatory)>Optional</option>
                    </select>
                    <label class="flex items-center gap-1 text-xs text-slate-600 cursor-pointer" title="Half fee students pay less of this fee">
                        <input type="checkbox" name="is_tuition" value="1" @checked($ft->is_tuition) class="rounded border-slate-300 text-primary focus:ring-primary">Tuition
                    </label>
                    <button type="submit" class="text-xs text-primary font-bold hover:underline">Save</button>
                </form>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No fee types added yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
