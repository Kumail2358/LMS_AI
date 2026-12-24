@extends('layouts.app')
@section('title', 'Parent Dashboard')

@section('content')
<div class="space-y-6">

    {{-- Hero --}}
    <div class="bg-primary rounded-2xl p-6 text-white relative overflow-hidden">
        <div class="relative z-10">
            <p class="text-white/60 text-xs font-semibold uppercase tracking-wider">Welcome,</p>
            <h2 class="text-2xl font-bold mt-1">{{ auth()->user()->name }}</h2>
            <p class="text-white/70 text-sm mt-0.5">{{ $childrenData->count() }} child(ren) enrolled</p>
        </div>
        <div class="absolute -right-10 -top-10 size-40 bg-white/5 rounded-full"></div>
    </div>

    {{-- Children cards --}}
    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($childrenData as $data)
        @php $child = $data['student']; @endphp
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center gap-3 mb-4">
                <div class="size-12 rounded-xl bg-primary flex items-center justify-center text-white font-bold text-lg">
                    {{ strtoupper(substr($child->user->name, 0, 1)) }}
                </div>
                <div>
                    <p class="font-bold text-slate-900">{{ $child->user->name }}</p>
                    <p class="text-xs text-slate-500">{{ $child->gradeLevel?->name }} • ID: {{ $child->student_id }}</p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 mb-4">
                <div class="bg-slate-50 rounded-lg p-3 text-center">
                    <p class="text-xs text-slate-500">Courses</p>
                    <p class="text-lg font-bold text-slate-900">{{ $data['current_courses'] }}</p>
                </div>
                <div class="bg-{{ $data['pending_invoices'] > 0 ? 'amber' : 'emerald' }}-50 rounded-lg p-3 text-center">
                    <p class="text-xs text-{{ $data['pending_invoices'] > 0 ? 'amber' : 'emerald' }}-600">Outstanding</p>
                    <p class="text-lg font-bold text-{{ $data['pending_invoices'] > 0 ? 'amber' : 'emerald' }}-700">@money($data['pending_invoices'])</p>
                </div>
            </div>

            <div class="flex gap-2">
                <a href="{{ route('fees.student', $child) }}"
                   class="flex-1 py-2 bg-primary text-white text-xs font-bold rounded-lg text-center hover:bg-primary-light transition-colors">
                    Fees
                </a>
                <a href="{{ route('records.show', $child) }}"
                   class="flex-1 py-2 border border-primary text-primary text-xs font-bold rounded-lg text-center hover:bg-primary/5 transition-colors">
                    Records
                </a>
            </div>
            <div class="flex gap-2 mt-2">
                @can('feature', 'homework')
                <a href="{{ route('homework', ['student' => $child->id]) }}"
                   class="flex-1 py-2 border border-slate-200 text-slate-600 text-xs font-bold rounded-lg text-center hover:bg-slate-50 transition-colors">
                    Homework
                </a>
                @endcan
                @can('feature', 'diary')
                <a href="{{ route('diary', ['student' => $child->id]) }}"
                   class="flex-1 py-2 border border-slate-200 text-slate-600 text-xs font-bold rounded-lg text-center hover:bg-slate-50 transition-colors">
                    Class Diary
                </a>
                @endcan
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center">
            <span class="material-symbols-outlined text-slate-300" style="font-size:48px">person_off</span>
            <p class="text-slate-500 mt-2">No students linked to your account.</p>
        </div>
        @endforelse
    </div>

    {{-- Announcements --}}
    @if($announcements->count() > 0)
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-bold text-slate-900">School Announcements</h3>
            <a href="{{ route('communications.announcements') }}" class="text-xs text-primary font-bold hover:underline">View All</a>
        </div>
        <div class="space-y-3">
            @foreach($announcements as $ann)
            <a href="{{ route('communications.announcements.show', $ann) }}"
               class="flex items-start gap-3 p-3 rounded-xl border border-slate-100 hover:border-primary transition-colors">
                <div class="size-8 rounded-lg bg-primary/10 flex items-center justify-center flex-shrink-0">
                    <span class="material-symbols-outlined text-primary" style="font-size:15px">campaign</span>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-slate-900 truncate">{{ $ann->title }}</p>
                    <p class="text-xs text-slate-500">{{ $ann->published_at?->diffForHumans() }}</p>
                </div>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
