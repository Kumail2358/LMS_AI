@extends('layouts.app')
@section('title', 'Students')

@php $select = 'bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none'; @endphp

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Students</h2>
            <p class="text-sm text-slate-500">{{ $students->total() }} found</p>
        </div>
        @can('students.manage')
        <div class="flex gap-2">
            <a href="{{ route('admin.promotion') }}" class="px-5 py-2.5 border border-slate-200 bg-white text-slate-700 rounded-xl text-sm font-bold hover:bg-slate-50 transition-colors">Promote a Class</a>
            <a href="{{ route('admin.students.import') }}" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Import from Excel</a>
        </div>
        @endcan
    </div>

    <form method="GET" class="flex flex-wrap gap-3 bg-white rounded-xl border border-slate-200 p-4">
        @foreach(request()->only('sort', 'direction') as $name => $value)
        @if(is_string($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
        @endforeach
        <input type="text" name="search" value="{{ request('search') }}" class="flex-1 min-w-40 {{ $select }}" placeholder="Student, admission no, parent name or phone...">
        <select name="grade_level_id" aria-label="Grade" class="{{ $select }}">
            <option value="">All Grades</option>
            @foreach($gradeLevels as $level)
            <option value="{{ $level->id }}" @selected(request('grade_level_id') == $level->id)>{{ $level->name }}</option>
            @endforeach
        </select>
        @if($campuses->count() > 1)
        <select name="campus_id" aria-label="Campus" class="{{ $select }}">
            <option value="">All Campuses</option>
            @foreach($campuses as $campus)
            <option value="{{ $campus->id }}" @selected(request('campus_id') == $campus->id)>{{ $campus->name }}</option>
            @endforeach
        </select>
        @endif
        <select name="status" aria-label="Status" class="{{ $select }}">
            @foreach(\App\Http\Controllers\Admin\StudentProfileController::STATUSES as $value => $label)
            <option value="{{ $value }}" @selected(request('status', 'active') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-6 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 transition-opacity">Filter</button>
    </form>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-left text-xs font-bold text-slate-500 uppercase">
                <tr>
                    <x-sort-heading column="name" label="Student" />
                    <x-sort-heading column="grade" label="Grade" />
                    <x-sort-heading column="parent" label="Parent" />
                    @can('fees.view')<x-sort-heading column="dues" label="Total Dues" first="desc" class="text-right" />@endcan
                    <th class="px-5 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($students as $student)
                @php
                $guardian = $student->guardians->sortByDesc('pivot.is_primary')->first();
                $seesFees = auth()->user()->can('fees.view');
                $dues     = $seesFees ? $student->invoices->sum(fn ($invoice) => $invoice->amountDue()) : 0;
                $pastDue  = $seesFees ? $student->invoices->filter(fn ($invoice) => $invoice->isOverdue())->sum(fn ($invoice) => $invoice->amountDue()) : 0;
                @endphp
                <tr class="{{ $pastDue > 0 ? 'bg-red-50 hover:bg-red-100' : 'hover:bg-slate-50' }} transition-colors">
                    <td class="px-5 py-4">
                        <p class="font-bold text-slate-900">{{ $student->name }}</p>
                        <p class="text-xs text-slate-500">{{ $student->student_id }}</p>
                    </td>
                    <td class="px-5 py-4 text-slate-600">
                        {{ $student->gradeLevel?->name ?? '—' }}
                        @if($campuses->count() > 1)<span class="block text-xs text-slate-500">{{ $student->campus?->name }}</span>@endif
                    </td>
                    <td class="px-5 py-4 text-slate-600">
                        {{ $guardian?->name ?? '—' }}
                        <span class="block text-xs text-slate-500">{{ $guardian?->user->phone }}</span>
                    </td>
                    @if($seesFees)
                    <td class="px-5 py-4 text-right whitespace-nowrap">
                        <a href="{{ route('fees.student', $student) }}" class="font-bold hover:underline {{ $pastDue > 0 ? 'text-red-700' : ($dues > 0 ? 'text-slate-900' : 'text-slate-400') }}">@money($dues)</a>
                        @if($pastDue > 0)<span class="block text-xs text-red-600 font-bold">{{ $pastDue < $dues ? auth()->user()->institution->formatMoney($pastDue) . ' past due' : 'Past due' }}</span>@endif
                    </td>
                    @endif
                    <td class="px-5 py-4 text-right whitespace-nowrap">
                        <a href="{{ route('records.show', $student) }}" class="text-xs text-primary font-bold hover:underline">Record</a>
                        @can('students.manage')
                        <a href="{{ route('admin.students.edit', $student) }}" class="ml-3 text-xs text-primary font-bold hover:underline">Edit</a>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-12 text-slate-400">No students found.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-5 py-4 border-t border-slate-100">{{ $students->withQueryString()->links() }}</div>
    </div>
</div>
@endsection
