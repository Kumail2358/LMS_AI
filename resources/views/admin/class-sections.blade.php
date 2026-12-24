@extends('layouts.app')
@section('title', 'Class Sections')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Class Sections</h2>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Add form --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Class Section</h3>
            <form method="POST" action="{{ route('admin.class-sections.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Section Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('name') border-red-400 @enderror"
                           placeholder="e.g. Grade 10 - Section A" required>
                </div>
                <x-campus-field :campuses="$campuses" :value="$campuses->first()->id" />
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Grade Level</label>
                    <select name="grade_level_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        <option value="">Select grade level...</option>
                        @foreach($gradeLevels as $gl)
                        <option value="{{ $gl->id }}" {{ old('grade_level_id') == $gl->id ? 'selected' : '' }}>{{ $gl->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Academic Year</label>
                    <select name="academic_year_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        @foreach($academicYears as $year)
                        <option value="{{ $year->id }}" {{ $year->is_current ? 'selected' : '' }}>{{ $year->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Capacity</label>
                    <input type="number" name="capacity" value="{{ old('capacity', 30) }}" min="1"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
                <x-field name="class_teacher_id" label="Class teacher" placeholder="None" :options="$teachers->mapWithKeys(fn ($t) => [$t->id => $t->name])" />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
                    Add Section
                </button>
            </form>
        </div>

        {{-- Sections list --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">
                All Sections ({{ $classSections->count() }})
            </div>
            @forelse($classSections as $section)
            <div class="flex items-center px-5 py-4 border-b border-slate-50 last:border-b-0">
                <div class="size-9 rounded-lg bg-primary/10 flex items-center justify-center mr-3 flex-shrink-0">
                    <span class="material-symbols-outlined text-primary" style="font-size:16px">class</span>
                </div>
                <div class="flex-1">
                    <p class="font-bold text-slate-900">{{ $section->name }}</p>
                    <p class="text-xs text-slate-500">
                        {{ $campuses->count() > 1 ? $section->campus?->name.' • ' : '' }}{{ $section->gradeLevel?->name ?? '—' }} •
                        {{ $section->academicYear?->name ?? '—' }} •
                        Capacity: {{ $section->capacity ?? 'N/A' }}
                    </p>
                </div>
                <a href="{{ route('admin.class-sections.students', $section) }}" class="text-xs text-primary font-bold hover:underline">Students</a>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No sections added yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
