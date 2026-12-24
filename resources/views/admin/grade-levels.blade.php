@extends('layouts.app')
@section('title', 'Grade Levels')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Grade Levels</h2>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Grade Level</h3>
            <form method="POST" action="{{ route('admin.grade-levels.store') }}" class="space-y-4">
                @csrf
                <x-field name="name" label="Name" placeholder="e.g. Class 5" required />
                <x-field name="order" label="Position in the list" type="number" min="0" :value="($gradeLevels->max('order') ?? 0) + 1" required />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Add Grade Level</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">All Grade Levels ({{ $gradeLevels->count() }})</div>
            @forelse($gradeLevels as $level)
            <div class="flex items-center px-5 py-4 border-b border-slate-50 last:border-b-0">
                <div class="flex-1">
                    <p class="font-bold text-slate-900">{{ $level->name }}</p>
                    <p class="text-xs text-slate-500">{{ $level->students_count }} student(s)</p>
                </div>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No grade levels yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
