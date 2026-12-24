@extends('layouts.app')
@section('title', 'Academic Years')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Academic Years & Semesters</h2>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Academic Years --}}
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <h3 class="font-bold text-slate-900 mb-4">Add Academic Year</h3>
                <form method="POST" action="{{ route('admin.academic-years.store') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Year Name *</label>
                        <input type="text" name="name" value="{{ old('name') }}"
                               class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                               placeholder="e.g. 2024-2025" required>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Start Date</label>
                            <input type="date" name="start_date" required value="{{ old('start_date') }}"
                                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">End Date</label>
                            <input type="date" name="end_date" required value="{{ old('end_date') }}"
                                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        </div>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_current" value="1" class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span class="text-sm font-medium text-slate-700">Mark as current year</span>
                    </label>
                    <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
                        Add Academic Year
                    </button>
                </form>
            </div>

            {{-- Existing academic years --}}
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                @forelse($academicYears as $year)
                <div class="flex items-center gap-3 px-5 py-4 border-b border-slate-50 last:border-b-0">
                    <div class="flex-1">
                        <p class="font-bold text-slate-900 flex items-center gap-2">
                            {{ $year->name }}
                            @if($year->is_current)
                            <span class="text-[10px] font-black px-1.5 py-0.5 bg-primary text-white rounded uppercase">Current</span>
                            @endif
                        </p>
                        <p class="text-xs text-slate-500">{{ $year->start_date?->format('M Y') }} — {{ $year->end_date?->format('M Y') }}</p>
                    </div>
                    <span class="text-xs text-slate-400">{{ $year->semesters->count() }} semesters</span>
                </div>
                @empty
                <p class="text-sm text-slate-400 text-center py-6">No academic years yet.</p>
                @endforelse
            </div>
        </div>

        {{-- Semesters --}}
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <h3 class="font-bold text-slate-900 mb-4">Add Semester</h3>
                <form method="POST" action="{{ route('admin.semesters.store') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Academic Year</label>
                        <select name="academic_year_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                            @foreach($academicYears as $year)
                            <option value="{{ $year->id }}">{{ $year->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Semester Name *</label>
                        <input type="text" name="name" value="{{ old('name') }}"
                               class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                               placeholder="e.g. First Semester" required>
                    </div>
                    <x-field name="term" label="Term" :options="['first' => 'First', 'second' => 'Second', 'third' => 'Third', 'summer' => 'Summer']" required />
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Start Date</label>
                            <input type="date" name="start_date" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">End Date</label>
                            <input type="date" name="end_date" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        </div>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_current" value="1" class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span class="text-sm font-medium text-slate-700">Mark as current semester</span>
                    </label>
                    <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
                        Add Semester
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
