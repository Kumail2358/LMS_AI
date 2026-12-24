@extends('layouts.app')
@section('title', 'Certificates')

@php $input = 'bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none'; @endphp

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h2 class="text-xl font-black text-slate-900">Certificates</h2>
        @if(!auth()->user()->campus_id)
        <a href="{{ route('admin.certificates.templates') }}" class="px-5 py-2.5 border border-slate-200 bg-white text-slate-700 rounded-xl text-sm font-bold hover:bg-slate-50">Templates</a>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
        <h3 class="font-bold text-slate-900">New Certificate</h3>
        <form method="GET" class="flex flex-wrap gap-3">
            <input type="text" name="student" value="{{ request('student') }}" required maxlength="100" aria-label="Student" placeholder="Student name or admission no" class="flex-1 min-w-52 {{ $input }}">
            <button type="submit" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Find Student</button>
        </form>
        @if($students)
        <div class="divide-y divide-slate-100">
            @forelse($students as $student)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm">
                <p class="flex-1 min-w-52"><span class="font-bold text-slate-900">{{ $student->name }}</span>
                    <span class="block text-xs text-slate-500">{{ collect([$student->student_id, $student->gradeLevel?->name, $student->status === 'active' ? null : ucfirst($student->status)])->filter()->implode(' • ') }}</span></p>
                @forelse($templates as $template)
                <a href="{{ route('admin.certificates.create', [$student, $template]) }}" class="text-xs text-primary font-bold hover:underline">{{ $template->title }}</a>
                @empty
                <span class="text-xs text-slate-500">Add a template first.</span>
                @endforelse
            </div>
            @empty
            <p class="text-sm text-slate-400 py-3">No student found.</p>
            @endforelse
        </div>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <h3 class="font-bold text-slate-900">Issued</h3>
            <form method="GET" class="flex gap-2">
                <input type="text" name="search" value="{{ request('search') }}" maxlength="100" aria-label="Search issued certificates" placeholder="Name or serial number" class="{{ $input }}">
                <button type="submit" class="px-4 py-2 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Search</button>
            </form>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-y border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr><th class="px-5 py-3">Serial</th><th class="px-3 py-3">Student</th><th class="px-3 py-3">Certificate</th><th class="px-3 py-3">Issued</th><th class="px-5 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($certificates as $certificate)
                <tr class="{{ $certificate->cancelled_at ? 'text-slate-400' : '' }}">
                    <td class="px-5 py-3 font-bold whitespace-nowrap">{{ $certificate->serial }}</td>
                    <td class="px-3 py-3">{{ $certificate->student_name }}</td>
                    <td class="px-3 py-3">{{ $certificate->title }}</td>
                    <td class="px-3 py-3 whitespace-nowrap">{{ $certificate->issued_on->format('d M Y') }}</td>
                    <td class="px-5 py-3 text-right"><a href="{{ route('admin.certificates.show', $certificate) }}" class="text-xs text-primary font-bold hover:underline">{{ $certificate->cancelled_at ? 'Cancelled' : 'Open' }}</a></td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-10 text-slate-400">No certificates{{ request('search') ? ' match your search' : ' yet' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-5 py-3">{{ $certificates->links() }}</div>
    </div>
</div>
@endsection
