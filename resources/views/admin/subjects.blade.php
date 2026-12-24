@extends('layouts.app')
@section('title', 'Subjects')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h2 class="text-xl font-black text-slate-900">Subjects</h2>
    </div>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Add form --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Subject</h3>
            <form method="POST" action="{{ route('admin.subjects.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Subject Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('name') border-red-400 @enderror"
                           placeholder="e.g. Mathematics" required>
                    @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Subject Code</label>
                    <input type="text" name="code" value="{{ old('code') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none uppercase"
                           placeholder="e.g. MATH101">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Department</label>
                    <select name="department_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        <option value="">None</option>
                        @foreach($departments as $dept)
                        <option value="{{ $dept->id }}" {{ old('department_id') == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>
                <x-field name="credit_hours" label="Credit hours" type="number" min="1" value="3" required />
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Description</label>
                    <textarea name="description" rows="2"
                              class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                              placeholder="Brief subject description...">{{ old('description') }}</textarea>
                </div>
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
                    Add Subject
                </button>
            </form>
        </div>

        {{-- Subjects list --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">
                All Subjects ({{ $subjects->count() }})
            </div>
            @forelse($subjects as $subject)
            <div class="flex items-center px-5 py-4 border-b border-slate-50 last:border-b-0">
                <div class="size-9 rounded-lg bg-primary/10 flex items-center justify-center mr-3 flex-shrink-0">
                    <span class="material-symbols-outlined text-primary" style="font-size:16px">menu_book</span>
                </div>
                <div class="flex-1">
                    <p class="font-bold text-slate-900">{{ $subject->name }}</p>
                    <p class="text-xs text-slate-500">{{ $subject->code ? $subject->code . ' • ' : '' }}{{ $subject->department?->name ?? 'No department' }}</p>
                </div>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No subjects added yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
