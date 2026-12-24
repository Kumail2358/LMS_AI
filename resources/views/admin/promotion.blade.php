@extends('layouts.app')
@section('title', 'Promote a Class')

@php $label = fn ($s) => $s->name . ' (' . $s->academicYear->name . ')'; @endphp

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.students') }}" class="text-xs text-primary font-bold hover:underline">Back to students</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">Promote a Class</h2>
        <p class="text-sm text-slate-500">Move students into a class section of the next academic year.</p>
    </div>

    <form method="GET" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-end gap-3">
        <div class="flex-1">
            <x-field name="from" label="From" placeholder="Choose a section" :value="$from?->id"
                     :options="$sections->mapWithKeys(fn ($s) => [$s->id => $label($s) . ($sections->pluck('campus_id')->unique()->count() > 1 ? ' • ' . $s->campus?->name : '')])" />
        </div>
        <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 transition-opacity">Show Students</button>
    </form>

    @if($from && $students->isEmpty())
    <p class="text-sm text-slate-500 text-center py-6">Nobody is left in {{ $from->name }}.</p>
    @elseif($from)
    <form method="POST" action="{{ route('admin.promotion.store', $from) }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf
        <x-field name="to" label="To" placeholder="Choose where they go" required
                 :options="$targets->mapWithKeys(fn ($s) => [$s->id => $label($s)])->put('alumni', 'Finished school (alumni)')" />
        @if($targets->isEmpty())
        <p class="text-xs text-slate-500">To promote this class, first create the next academic year, its class sections and their courses.</p>
        @endif

        <div>
            <p class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Students</p>
            <div class="border border-slate-200 rounded-xl divide-y divide-slate-100 max-h-96 overflow-y-auto">
                @foreach($students as $student)
                <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-slate-50">
                    <input type="checkbox" name="student_ids[]" value="{{ $student->id }}" @checked(in_array($student->id, old('student_ids', $students->modelKeys())))
                           class="rounded border-slate-300 text-primary focus:ring-primary">
                    <span class="text-sm text-slate-900">{{ $student->name }}</span>
                    <span class="ml-auto text-xs text-slate-500">{{ $student->student_id }}</span>
                </label>
                @endforeach
            </div>
            <p class="text-xs text-slate-500 mt-1.5">Untick anyone who is repeating the year. They stay in {{ $from->name }} until you move them.</p>
        </div>
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Move Students</button>
    </form>
    @endif
</div>
@endsection
