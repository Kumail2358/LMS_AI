@extends('layouts.app')
@section('title', ($assignment->exists ? 'Edit' : 'New') . ' Assignment')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('teacher.assignments', $course) }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">{{ $assignment->exists ? 'Edit Assignment' : 'New Assignment' }}</h2>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <form method="POST" enctype="multipart/form-data"
              action="{{ $assignment->exists ? route('teacher.assignments.update', [$course, $assignment]) : route('teacher.assignments.store', $course) }}"
              class="space-y-5">
            @csrf
            @if($assignment->exists) @method('PUT') @endif

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Title *</label>
                <input type="text" name="title" value="{{ old('title', $assignment->title) }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('title') border-red-400 @enderror"
                       placeholder="Assignment title" required>
                @error('title')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Description</label>
                <textarea name="description" rows="4"
                          class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                          placeholder="Describe the assignment requirements...">{{ old('description', $assignment->description) }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Due Date *</label>
                    <input type="datetime-local" name="due_date"
                           value="{{ old('due_date', $assignment->due_date?->format('Y-m-d\TH:i')) }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                           required>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Maximum Marks *</label>
                    <input type="number" name="max_marks" value="{{ old('max_marks', ($assignment->max_marks ?? 100) + 0) }}" required
                           min="1" max="1000" step="0.5"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Passing Marks *</label>
                <input type="number" name="passing_marks" value="{{ old('passing_marks', ($assignment->passing_marks ?? 50) + 0) }}"
                       min="0" max="1000" step="0.5" required
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>

            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="online_submission" value="1" {{ ($errors->any() ? old('online_submission') : $assignment->online_submission) ? 'checked' : '' }}
                       class="rounded border-slate-300 text-primary focus:ring-primary">
                <span class="text-sm font-medium text-slate-700">Students hand this in online <span class="font-normal text-slate-500">(untick for notebook work)</span></span>
            </label>

            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="allow_late_submission" value="1" {{ old('allow_late_submission', $assignment->allow_late_submission) ? 'checked' : '' }}
                       class="rounded border-slate-300 text-primary focus:ring-primary">
                <span class="text-sm font-medium text-slate-700">Accept late submissions</span>
            </label>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Type</label>
                <select name="type" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                    @foreach(['assignment','quiz','exam','project','lab_report'] as $t)
                    <option value="{{ $t }}" {{ old('type', $assignment->type ?? 'assignment') == $t ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $t)) }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Attachment (optional)</label>
                <label class="block border-2 border-dashed border-slate-200 rounded-xl p-4 cursor-pointer hover:border-primary transition-colors">
                    <input type="file" name="attachment" class="hidden" accept=".pdf,.doc,.docx,.ppt,.pptx">
                    <div class="flex items-center justify-center gap-2 text-slate-500 hover:text-primary">
                        <span class="material-symbols-outlined">upload_file</span>
                        <span class="text-sm">Click to upload PDF, DOC, or PPT</span>
                    </div>
                </label>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:18px">save</span>
                    {{ $assignment->exists ? 'Update' : 'Create' }} Assignment
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
