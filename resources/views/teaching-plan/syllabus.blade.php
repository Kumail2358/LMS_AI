@extends('layouts.app')
@section('title', 'Syllabus')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('teaching-plan') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to the teaching plan">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $subject->name }}, {{ $gradeLevel->name }}: Syllabus</h2>
            <p class="text-sm text-slate-500">Every section of {{ $gradeLevel->name }} uses this syllabus, and it stays for the next year.</p>
        </div>
    </div>

    @if($errors->any())
    <ul class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700 space-y-1">
        <li class="font-bold">Nothing was saved.</li>
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
    @endif

    <form method="POST" action="{{ route('teaching-plan.syllabus.update', [$subject, $gradeLevel]) }}">
        @csrf @method('PUT')
        <div class="grid lg:grid-cols-3 gap-6 items-start">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
                <h3 class="px-5 py-4 font-bold text-slate-900">Topics ({{ $topics->count() }})</h3>
                @forelse($topics as $topic)
                @php $field = "topics[{$topic->id}]"; $old = "topics.{$topic->id}"; @endphp
                <div class="px-5 py-3 flex items-center gap-2 flex-wrap">
                    <input type="number" name="{{ $field }}[position]" aria-label="Order" value="{{ old("{$old}.position", $topic->position) }}" min="0" max="9999" required class="w-16 bg-slate-50 border border-slate-200 rounded-lg px-2 py-2 text-sm">
                    <input type="text" name="{{ $field }}[chapter]" aria-label="Chapter" placeholder="Chapter" value="{{ old("{$old}.chapter", $topic->chapter) }}" maxlength="100" class="w-48 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                    <input type="text" name="{{ $field }}[title]" aria-label="Topic" value="{{ old("{$old}.title", $topic->title) }}" maxlength="255" required class="flex-1 min-w-48 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                    @if($topic->coverage_count)
                    <span class="w-20 text-xs text-slate-500">Taught</span>
                    @else
                    <label class="w-20 flex items-center gap-1.5 text-xs text-slate-600"><input type="checkbox" name="{{ $field }}[remove]" value="1" @checked(old("{$old}.remove")) class="rounded border-slate-300 text-red-600 focus:ring-red-500"> Remove</label>
                    @endif
                </div>
                @empty
                <p class="px-5 py-8 text-sm text-slate-500 text-center">No topics yet. Add them in the box, one on each line.</p>
                @endforelse
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
                <h3 class="font-bold text-slate-900">Add Topics</h3>
                <x-field name="new_chapter" label="Chapter" placeholder="Chapter 1: Fractions" maxlength="100" />
                <div>
                    <label for="field-new_topics" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Topics, one on each line</label>
                    <textarea id="field-new_topics" name="new_topics" rows="8" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old('new_topics') }}</textarea>
                </div>
                <p class="text-xs text-slate-500">To move a topic, change its number. A topic that has been taught cannot be removed.</p>
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Syllabus</button>
            </div>
        </div>
    </form>
</div>
@endsection
