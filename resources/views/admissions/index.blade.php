@extends('layouts.app')
@section('title', 'Admissions Management')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-xl font-black text-slate-900">Admissions</h2>
            <p class="text-sm text-slate-500">Review and process student applications</p>
        </div>
        <a href="{{ route('admin.admissions.create') }}" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 transition-opacity flex items-center gap-2">
            <span class="material-symbols-outlined" style="font-size:18px">add</span> Add Request
        </a>
    </div>

    {{-- Stats row --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @php
        $statColors = ['submitted'=>'amber','accepted'=>'emerald','rejected'=>'red','enrolled'=>'blue'];
        @endphp
        @foreach(['submitted','accepted','rejected','enrolled'] as $status)
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xl font-black text-slate-900">{{ $statusCounts[$status] ?? 0 }}</p>
            <p class="text-xs font-bold text-{{ $statColors[$status] }}-600 uppercase mt-0.5">{{ $status }}</p>
        </div>
        @endforeach
    </div>

    {{-- Filter bar --}}
    <form method="GET" class="flex flex-wrap gap-3 bg-white rounded-xl border border-slate-200 p-4">
        <input type="text" name="search" value="{{ request('search') }}"
               class="flex-1 min-w-40 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none"
               placeholder="Search by name or ID...">
        <select name="status" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <option value="">All Statuses</option>
            @foreach(['submitted','under_review','waitlisted','accepted','rejected','enrolled','draft'] as $s)
            <option value="{{ $s }}" {{ request('status')==$s?'selected':'' }}>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-6 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 transition-opacity">
            Filter
        </button>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Applicant</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">App #</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Grade</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Status</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Applied</th>
                    <th class="px-5 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($admissions as $app)
                @php
                $badge = ['submitted'=>'bg-amber-50 text-amber-700 border-amber-200','accepted'=>'bg-emerald-50 text-emerald-700 border-emerald-200','rejected'=>'bg-red-50 text-red-700 border-red-200','enrolled'=>'bg-blue-50 text-blue-700 border-blue-200'][$app->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                @endphp
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-3">
                            <div class="size-8 rounded-full bg-primary flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
                                {{ strtoupper(substr($app->full_name, 0, 1)) }}
                            </div>
                            <div>
                                <p class="font-bold text-slate-900">{{ $app->full_name }}</p>
                                <p class="text-xs text-slate-500">{{ $app->email ?? $app->guardian_phone }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="px-5 py-4 text-slate-600 hidden md:table-cell font-mono text-xs">{{ $app->application_number }}</td>
                    <td class="px-5 py-4 text-slate-600 hidden md:table-cell">{{ $app->gradeLevel?->name ?? '—' }}</td>
                    <td class="px-5 py-4">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold border {{ $badge }} capitalize">{{ str_replace('_', ' ', $app->status) }}</span>
                    </td>
                    <td class="px-5 py-4 text-slate-500 text-xs hidden md:table-cell">{{ $app->created_at->format('M d, Y') }}</td>
                    <td class="px-5 py-4">
                        <a href="{{ route('admin.admissions.show', $app) }}"
                           class="p-1.5 rounded-lg hover:bg-slate-100 text-slate-400 hover:text-primary transition-colors inline-flex">
                            <span class="material-symbols-outlined" style="font-size:16px">open_in_new</span>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center py-12 text-slate-400">
                        <span class="material-symbols-outlined" style="font-size:36px">inbox</span>
                        <p class="mt-2">No applications found.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        @if($admissions instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="px-5 py-4 border-t border-slate-100">
            {{ $admissions->withQueryString()->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
