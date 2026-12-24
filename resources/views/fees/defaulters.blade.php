@extends('layouts.app')
@section('title', 'Fee Defaulters')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4 flex-wrap">
        <a href="{{ route('admin.fees') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to fees">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div class="flex-1">
            <h2 class="text-xl font-black text-slate-900">Fee Defaulters</h2>
            <p class="text-sm text-slate-500">{{ $defaulters->count() }} student(s) owe @money($defaulters->sum('due')) past the due date</p>
        </div>
        @can('messages.manage')
        <a href="{{ route('admin.messages', ['audience' => 'overdue'] + request()->only('campus_id', 'grade_level_id')) }}" class="px-5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Message Parents</a>
        @endcan
        <a href="{{ route('admin.fees.defaulters.download', request()->only('campus_id', 'grade_level_id')) }}" class="px-5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Download Excel</a>
    </div>

    <form method="GET" class="flex flex-wrap gap-3 bg-white rounded-xl border border-slate-200 p-4">
        @if($campuses->count() > 1)
        <select name="campus_id" aria-label="Campus" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <option value="">All Campuses</option>
            @foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected(request('campus_id') == $campus->id)>{{ $campus->name }}</option>@endforeach
        </select>
        @endif
        <select name="grade_level_id" aria-label="Class" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
            <option value="">All Classes</option>
            @foreach($gradeLevels as $grade)<option value="{{ $grade->id }}" @selected(request('grade_level_id') == $grade->id)>{{ $grade->name }}</option>@endforeach
        </select>
        <button type="submit" class="px-6 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Filter</button>
    </form>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr>
                    <th class="px-5 py-3.5">Student</th>
                    <th class="px-5 py-3.5">Class</th>
                    <th class="px-5 py-3.5">Parent</th>
                    <th class="px-5 py-3.5 text-right">Unpaid Bills</th>
                    <th class="px-5 py-3.5">Due Since</th>
                    <th class="px-5 py-3.5 text-right">Amount Due</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($defaulters as $row)
                <tr>
                    <td class="px-5 py-4">
                        <a href="{{ route('fees.student', $row['student']) }}" class="font-bold text-slate-900 hover:text-primary">{{ $row['student']->user->name }}</a>
                        <p class="text-xs text-slate-500">{{ $row['student']->student_id }}</p>
                    </td>
                    <td class="px-5 py-4 text-slate-600">{{ $row['student']->gradeLevel?->name }}@if($campuses->count() > 1)<p class="text-xs text-slate-400">{{ $row['student']->campus?->name }}</p>@endif</td>
                    <td class="px-5 py-4 text-slate-600">{{ $row['guardian']?->user->name ?? 'None on record' }}<p class="text-xs text-slate-400">{{ $row['guardian']?->user->phone }}</p></td>
                    <td class="px-5 py-4 text-right">{{ $row['bills'] }}</td>
                    <td class="px-5 py-4 text-slate-600">{{ $row['since']->format('M d, Y') }}</td>
                    <td class="px-5 py-4 text-right font-bold text-red-600">@money($row['due'])</td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-10 text-slate-400">Nobody owes fees past the due date.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
