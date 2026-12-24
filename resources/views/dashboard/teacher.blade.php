@extends('layouts.app')
@section('title', 'Teacher Dashboard')

@section('content')
<div class="space-y-6">

    {{-- Hero card --}}
    <div class="bg-primary rounded-2xl p-6 text-white relative overflow-hidden">
        <div class="relative z-10 flex items-start justify-between">
            <div>
                <p class="text-white/60 text-xs font-semibold uppercase tracking-wider">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }},</p>
                <h2 class="text-2xl font-bold mt-1">{{ auth()->user()->name }}</h2>
                @if($teacher)
                <p class="text-white/70 text-sm mt-0.5">{{ $teacher->department?->name ?? 'Teacher' }} • {{ $teacher->employee_id }}</p>
                @endif
            </div>
            <div class="hidden md:block">
                <div class="bg-white/10 rounded-xl p-3 text-center border border-white/10 backdrop-blur-sm">
                    <p class="text-white/60 text-[10px] uppercase">Active Courses</p>
                    <p class="text-2xl font-bold">{{ $courses->count() }}</p>
                </div>
            </div>
        </div>
        <div class="absolute -right-10 -top-10 size-40 bg-white/5 rounded-full"></div>
    </div>

    {{-- Quick stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @php
        $qs = [
            ['feature'=>'homework','icon'=>'assignment','label'=>'Pending Submissions','value'=>$pendingSubmissions,'color'=>'amber'],
            ['icon'=>'fact_check','label'=>'Attendance Today',   'value'=>$todayAttendanceTaken ? 'Done' : 'Pending','color'=>$todayAttendanceTaken?'emerald':'red'],
            ['feature'=>'homework','icon'=>'upcoming',  'label'=>'Upcoming Deadlines', 'value'=>$upcomingAssignments->count(),'color'=>'blue'],
            ['icon'=>'campaign',  'label'=>'Announcements',      'value'=>$recentAnnouncements->count(),'color'=>'violet'],
        ];
        $c = ['amber'=>'bg-amber-50 text-amber-600','emerald'=>'bg-emerald-50 text-emerald-600','red'=>'bg-red-50 text-red-600','blue'=>'bg-blue-50 text-blue-600','violet'=>'bg-violet-50 text-violet-600'];
        @endphp
        @foreach($qs as $q)
        @continue(isset($q['feature']) && auth()->user()->cannot('feature', $q['feature']))
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="size-9 rounded-lg {{ $c[$q['color']] }} flex items-center justify-center mb-3">
                <span class="material-symbols-outlined" style="font-size:18px">{{ $q['icon'] }}</span>
            </div>
            <p class="text-lg font-bold text-slate-900">{{ $q['value'] }}</p>
            <p class="text-xs text-slate-500">{{ $q['label'] }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Current Courses --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold text-slate-900">My Courses</h3>
                <a href="{{ route('teacher.courses') }}" class="text-xs text-primary font-bold hover:underline">View All</a>
            </div>
            <div class="space-y-3">
                @forelse($courses as $course)
                <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 hover:border-slate-200 transition-colors">
                    <div class="size-10 rounded-lg bg-primary flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-white" style="font-size:18px">{{ $course->subject->icon ?? 'menu_book' }}</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-bold text-slate-900 truncate">{{ $course->subject->name }}</p>
                        <p class="text-xs text-slate-500">{{ $course->classSection->name }} • {{ $course->enrollments_count ?? 0 }} students</p>
                    </div>
                    <a href="{{ route('teacher.course.students', $course) }}"
                       class="p-1.5 rounded-lg hover:bg-slate-100 text-slate-400 hover:text-primary transition-colors">
                        <span class="material-symbols-outlined" style="font-size:16px">arrow_forward</span>
                    </a>
                </div>
                @empty
                <p class="text-sm text-slate-400 text-center py-4">No courses assigned this semester.</p>
                @endforelse
            </div>
        </div>

        {{-- Upcoming Assignments --}}
        @can('feature', 'homework')
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold text-slate-900">Upcoming Due Dates</h3>
            </div>
            <div class="space-y-3">
                @forelse($upcomingAssignments as $a)
                <div class="flex items-start gap-3 border-l-4 border-primary pl-3 py-1">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold text-slate-900 truncate">{{ $a->title }}</p>
                        <p class="text-xs text-slate-500">{{ $a->course->subject->name ?? '' }} • Due {{ $a->due_date->format('M d, Y') }}</p>
                    </div>
                    @if($a->isOverdue())
                    <span class="text-[10px] font-bold text-red-600 bg-red-50 px-1.5 py-0.5 rounded uppercase">Overdue</span>
                    @else
                    <span class="text-[10px] font-bold text-primary bg-primary/10 px-1.5 py-0.5 rounded uppercase">{{ $a->due_date->diffForHumans() }}</span>
                    @endif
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
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-slate-900">Latest Announcements</h3>
            <a href="{{ route('communications.announcements') }}" class="text-xs text-primary font-bold hover:underline">All</a>
        </div>
        <div class="grid md:grid-cols-3 gap-3">
            @foreach($recentAnnouncements as $ann)
            <a href="{{ route('communications.announcements.show', $ann) }}"
               class="block p-3 rounded-xl border border-slate-100 hover:border-primary hover:shadow-md transition-all">
                <div class="flex items-center gap-2 mb-2">
                    <span class="material-symbols-outlined text-primary" style="font-size:16px">campaign</span>
                    <span class="text-[10px] font-bold text-primary uppercase">{{ $ann->priority }}</span>
                </div>
                <p class="text-sm font-semibold text-slate-900 truncate">{{ $ann->title }}</p>
                <p class="text-xs text-slate-500 mt-0.5">{{ $ann->published_at?->diffForHumans() }}</p>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
