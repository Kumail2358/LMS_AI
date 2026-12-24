@extends('layouts.app')
@section('title', 'Student Dashboard')

@section('content')
<div class="space-y-6">

    {{-- Hero --}}
    <div class="bg-primary rounded-2xl p-6 text-white relative overflow-hidden">
        <div class="relative z-10 flex items-start justify-between">
            <div>
                <p class="text-white/60 text-xs font-semibold uppercase tracking-wider">Hello,</p>
                <h2 class="text-2xl font-bold mt-1">{{ auth()->user()->name }}</h2>
                @if($student)
                <p class="text-white/70 text-sm mt-0.5">{{ $student->gradeLevel?->name ?? 'Student' }} • ID: {{ $student->student_id }}</p>
                @endif
            </div>
            <div class="hidden md:grid grid-cols-2 gap-2">
                <div class="bg-white/10 rounded-xl p-3 border border-white/10 backdrop-blur-sm text-center">
                    <p class="text-white/60 text-[10px] uppercase">Courses</p>
                    <p class="text-xl font-bold">{{ $courses->count() }}</p>
                </div>
                <div class="bg-white/10 rounded-xl p-3 border border-white/10 backdrop-blur-sm text-center">
                    <p class="text-white/60 text-[10px] uppercase">Progress</p>
                    <p class="text-xl font-bold">{{ $semesterProgress }}%</p>
                </div>
            </div>
        </div>
        <div class="absolute -right-10 -top-10 size-40 bg-white/5 rounded-full"></div>
    </div>

    {{-- Pending fees alert --}}
    @if($pendingInvoices->count() > 0)
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 flex items-center gap-3">
        <span class="material-symbols-outlined text-amber-600">warning</span>
        <div class="flex-1 min-w-0">
            <p class="text-sm font-bold text-amber-800">{{ $pendingInvoices->count() }} pending invoice(s) – Total: @money($pendingInvoices->sum(fn ($i) => $i->amountDue()))</p>
            <p class="text-xs text-amber-700 mt-0.5">Please settle your fees before the due date to avoid penalties.</p>
        </div>
        <a href="{{ route('fees.index') }}" class="px-3 py-1.5 bg-amber-600 text-white text-xs font-bold rounded-lg hover:bg-amber-700 transition-colors flex-shrink-0">
            View Fees
        </a>
    </div>
    @endif

    <div class="grid md:grid-cols-5 gap-6">
        {{-- Courses progress --}}
        <div class="md:col-span-3 bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold text-slate-900">My Courses</h3>
                <a href="{{ route('student.progress') }}" class="text-xs text-primary font-bold hover:underline">Detailed View</a>
            </div>
            <div class="space-y-3">
                @forelse($courses as $course)
                @php
                    $totalA = $course->assignments->count();
                    $submitted = $totalA > 0 ? \App\Models\Submission::where('student_id', $student->id)->whereIn('assignment_id', $course->assignments->pluck('id'))->whereIn('status',['submitted','graded'])->count() : 0;
                    $pct = $totalA > 0 ? round($submitted/$totalA*100) : 0;
                @endphp
                <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-100">
                    <div class="size-10 rounded-lg bg-primary flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-white" style="font-size:18px">{{ $course->subject->icon ?? 'menu_book' }}</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between mb-1">
                            <p class="text-sm font-bold text-slate-900 truncate">{{ $course->subject->name }}</p>
                            <span class="text-sm font-black text-primary ml-2">{{ $pct }}%</span>
                        </div>
                        <p class="text-xs text-slate-500 mb-2">{{ $course->teacher->user->name ?? 'TBA' }}</p>
                        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full bg-primary rounded-full transition-all" style="width:{{ $pct }}%"></div>
                        </div>
                    </div>
                </div>
                @empty
                <p class="text-sm text-slate-400 text-center py-4">No courses enrolled this semester.</p>
                @endforelse
            </div>
        </div>

        {{-- Upcoming deadlines --}}
        @can('feature', 'homework')
        <div class="md:col-span-2 bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold text-slate-900">Deadlines</h3>
                <a href="{{ route('student.assignments') }}" class="text-xs text-primary font-bold hover:underline">All</a>
            </div>
            <div class="space-y-3">
                @forelse($upcomingDeadlines as $d)
                @php $urgent = now()->diffInHours($d->due_date) <= 24; @endphp
                <div class="flex items-center gap-3 border-l-4 {{ $urgent ? 'border-red-500' : 'border-primary' }} pl-3 py-1">
                    <div class="flex-shrink-0 text-center w-9">
                        <span class="text-[10px] font-black {{ $urgent ? 'text-red-600' : 'text-slate-500' }} uppercase block">{{ $d->due_date->format('M') }}</span>
                        <span class="text-lg font-black leading-none text-slate-900">{{ $d->due_date->format('d') }}</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        @if($urgent)
                        <span class="text-[9px] font-black uppercase px-1 py-0.5 border border-red-500 text-red-600 block mb-1">URGENT</span>
                        @endif
                        <p class="text-sm font-bold text-slate-900 truncate">{{ $d->title }}</p>
                        <p class="text-xs text-slate-500 truncate">{{ $d->course->subject->name ?? '' }}</p>
                    </div>
                </div>
                @empty
                <p class="text-sm text-slate-400 text-center py-4">No upcoming deadlines.</p>
                @endforelse
            </div>
        </div>
        @endcan
    </div>

    {{-- Announcements --}}
    @if($recentAnnouncements->count() > 0)
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-bold text-slate-900">Announcements</h3>
            <a href="{{ route('communications.announcements') }}" class="text-xs text-primary font-bold hover:underline">View All</a>
        </div>
        <div class="grid md:grid-cols-3 gap-3">
            @foreach($recentAnnouncements as $ann)
            <a href="{{ route('communications.announcements.show', $ann) }}"
               class="block p-3 rounded-xl border border-slate-100 hover:border-primary hover:shadow-md transition-all">
                <span class="text-[10px] font-bold text-primary uppercase bg-primary/10 px-1.5 py-0.5 rounded">{{ $ann->category ?? $ann->priority }}</span>
                <p class="text-sm font-semibold text-slate-900 mt-2 truncate">{{ $ann->title }}</p>
                <p class="text-xs text-slate-500 mt-0.5">{{ $ann->published_at?->diffForHumans() }}</p>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
