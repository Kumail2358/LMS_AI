@extends('layouts.app')
@section('title', 'Departments')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Departments</h2>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Department</h3>
            <form method="POST" action="{{ route('admin.departments.store') }}" class="space-y-4">
                @csrf
                <x-field name="name" label="Name" placeholder="e.g. Science" required />
                <x-field name="code" label="Code" placeholder="e.g. SCI" />
                <x-field name="head_name" label="Head of department" />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Add Department</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">All Departments ({{ $departments->count() }})</div>
            @forelse($departments as $department)
            <div class="flex items-center px-5 py-4 border-b border-slate-50 last:border-b-0">
                <div class="flex-1">
                    <p class="font-bold text-slate-900">{{ $department->name }}</p>
                    <p class="text-xs text-slate-500">{{ $department->head_name ? $department->head_name.' • ' : '' }}{{ $department->teachers_count }} teacher(s) • {{ $department->subjects_count }} subject(s)</p>
                </div>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No departments yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
