@extends('layouts.app')
@section('title', ($announcement->exists ?? false) ? 'Edit Announcement' : 'New Announcement')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('communications.announcements') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">
            {{ ($announcement->exists ?? false) ? 'Edit Announcement' : 'New Announcement' }}
        </h2>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <form method="POST" enctype="multipart/form-data"
              action="{{ ($announcement->exists ?? false) ? route('announcements.update', $announcement) : route('announcements.store') }}"
              class="space-y-5">
            @csrf
            @if($announcement->exists ?? false) @method('PUT') @endif

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Title *</label>
                <input type="text" name="title" value="{{ old('title', $announcement->title ?? '') }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('title') border-red-400 @enderror"
                       placeholder="Announcement title" required>
                @error('title')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Content *</label>
                <textarea name="body" rows="6"
                          class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none @error('body') border-red-400 @enderror"
                          placeholder="Write your announcement..." required>{{ old('body', $announcement->body ?? '') }}</textarea>
                @error('body')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Priority</label>
                    <select name="priority" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        @foreach(['normal','low','high','urgent'] as $p)
                        <option value="{{ $p }}" {{ old('priority', $announcement->priority ?? 'normal') == $p ? 'selected' : '' }}>{{ ucfirst($p) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Audience</label>
                    <select name="audience" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        @foreach(['all','students','teachers','parents','admin'] as $a)
                        <option value="{{ $a }}" {{ old('audience', $announcement->audience ?? 'all') == $a ? 'selected' : '' }}>{{ ucfirst($a) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Category</label>
                    <input type="text" name="category" value="{{ old('category', $announcement->category ?? '') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                           placeholder="e.g. Academic, Event, Policy">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Publish Date</label>
                    <input type="datetime-local" name="published_at"
                           value="{{ old('published_at', isset($announcement) && $announcement->published_at ? $announcement->published_at->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i')) }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Attachment (optional)</label>
                <label class="block border-2 border-dashed border-slate-200 rounded-xl p-4 cursor-pointer hover:border-primary transition-colors">
                    <input type="file" name="attachment" class="hidden">
                    <div class="flex items-center justify-center gap-2 text-slate-500">
                        <span class="material-symbols-outlined">upload_file</span>
                        <span class="text-sm">Click to upload file</span>
                    </div>
                </label>
            </div>

            <div class="flex justify-end gap-3">
                <a href="{{ route('communications.announcements') }}"
                   class="px-6 py-3 border border-slate-200 text-slate-600 rounded-xl font-bold text-sm hover:bg-slate-50 transition-colors">
                    Cancel
                </a>
                <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:18px">{{ ($announcement->exists ?? false) ? 'save' : 'send' }}</span>
                    {{ ($announcement->exists ?? false) ? 'Update' : 'Publish' }} Announcement
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
