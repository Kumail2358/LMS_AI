@extends('layouts.app')
@section('title', 'Campuses')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Campuses</h2>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Campus</h3>
            <form method="POST" action="{{ route('admin.campuses.store') }}" class="space-y-4">
                @csrf
                <x-field name="name" label="Name" placeholder="e.g. Gulshan Campus" required />
                <x-field name="address" label="Address" />
                <x-field name="phone" label="Phone" type="tel" />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Add Campus</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">All Campuses ({{ $campuses->count() }})</div>
            @foreach($campuses as $campus)
            <details class="px-5 py-4 border-b border-slate-50 last:border-b-0">
                <summary class="cursor-pointer">
                    <span class="font-bold text-slate-900">{{ $campus->name }}</span>
                    <span class="block text-xs text-slate-500">{{ $campus->address ? $campus->address.' • ' : '' }}{{ $campus->students_count }} student(s) • {{ $campus->staff_count }} staff only at this campus</span>
                </summary>
                <form method="POST" action="{{ route('admin.campuses.update', $campus) }}" class="space-y-3 mt-4">
                    @csrf @method('PUT')
                    @foreach(['name' => 'Name', 'address' => 'Address', 'phone' => 'Phone'] as $field => $label)
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">{{ $label }}
                        <input type="text" name="{{ $field }}" value="{{ $campus->$field }}" @required($field === 'name')
                               class="mt-1.5 w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-normal normal-case tracking-normal focus:ring-2 focus:ring-primary outline-none">
                    </label>
                    @endforeach
                    <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90 transition-opacity">Save</button>
                </form>
            </details>
            @endforeach
        </div>
    </div>
</div>
@endsection
