@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
<div class="space-y-6">

    {{-- Welcome banner --}}
    <div class="bg-primary rounded-2xl p-6 text-white relative overflow-hidden">
        <div class="relative z-10">
            <p class="text-white/70 text-xs font-semibold uppercase tracking-wider">Welcome back,</p>
            <h2 class="text-2xl font-bold mt-1">{{ auth()->user()->name }}</h2>
            <p class="text-white/60 text-sm mt-0.5">{{ $institution->name }}{{ auth()->user()->campus ? ' • '.auth()->user()->campus->name : '' }}</p>
        </div>
        <div class="absolute -right-10 -top-10 size-40 bg-white/5 rounded-full"></div>
        <div class="absolute right-10 -bottom-8 size-24 bg-white/5 rounded-full"></div>
    </div>

    {{-- Stats grid --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
        @php
        $statCards = [
            ['label'=>'Students',       'value'=>$stats['total_students'],        'icon'=>'school',             'color'=>'blue'],
            ['label'=>'Teachers',        'value'=>$stats['total_teachers'],        'icon'=>'supervisor_account', 'color'=>'violet'],
            ['label'=>'Courses',         'value'=>$stats['total_courses'],         'icon'=>'menu_book',          'color'=>'emerald'],
            ['can'=>'fees.view', 'label'=>'Pending Invoices','value'=>$stats['pending_invoices'],      'icon'=>'receipt_long',       'color'=>'amber'],
            ['can'=>'fees.view', 'label'=>'Overdue',         'value'=>$stats['overdue_invoices'],      'icon'=>'warning',            'color'=>'red'],
            ['can'=>'fees.view', 'label'=>'Revenue (Month)', 'value'=>$institution->formatMoney($stats['revenue_this_month']),'icon'=>'payments','color'=>'teal'],
        ];
        $colorMap = ['blue'=>'bg-blue-50 text-blue-600','violet'=>'bg-violet-50 text-violet-600','emerald'=>'bg-emerald-50 text-emerald-600','amber'=>'bg-amber-50 text-amber-600','red'=>'bg-red-50 text-red-600','teal'=>'bg-teal-50 text-teal-600'];
        @endphp

        @foreach($statCards as $card)
        @continue(isset($card['can']) && auth()->user()->cannot($card['can']))
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-col gap-3 shadow-sm">
            <div class="size-9 rounded-lg {{ $colorMap[$card['color']] }} flex items-center justify-center">
                <span class="material-symbols-outlined" style="font-size:18px">{{ $card['icon'] }}</span>
            </div>
            <div>
                <p class="text-xl font-bold text-slate-900">{{ $card['value'] }}</p>
                <p class="text-xs text-slate-500 font-medium">{{ $card['label'] }}</p>
            </div>
        </div>
        @endforeach
    </div>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Quick Actions --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Quick Actions</h3>
            <div class="grid grid-cols-2 gap-3">
                @php
                $actions = [
                    ['href'=>route('admin.users.create'),   'icon'=>'person_add',   'label'=>'Add User', 'can'=>'users.manage'],
                    ['href'=>route('admin.admissions'),     'icon'=>'how_to_reg',   'label'=>'Admissions', 'can'=>'admissions.manage'],
                    ['href'=>route('admin.fees'),           'icon'=>'payments',     'label'=>'Fee Reports', 'can'=>'fees.view'],
                    ['href'=>route('announcements.create'), 'icon'=>'campaign',     'label'=>'Announce', 'can'=>'announcements.manage'],
                    ['href'=>route('admin.academic-years'), 'icon'=>'calendar_today','label'=>'Academic Yr', 'can'=>'academics.manage'],
                    ['href'=>route('admin.class-sections'), 'icon'=>'class',        'label'=>'Sections', 'can'=>'academics.manage'],
                ];
                @endphp
                @foreach($actions as $a)
                @continue(auth()->user()->cannot($a['can']))
                <a href="{{ $a['href'] }}"
                   class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-100 hover:border-primary hover:bg-primary/5 transition-colors text-sm font-medium text-slate-700 hover:text-primary">
                    <span class="material-symbols-outlined text-primary" style="font-size:18px">{{ $a['icon'] }}</span>
                    {{ $a['label'] }}
                </a>
                @endforeach
            </div>
        </div>

        {{-- Recent Announcements --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold text-slate-900">Recent Announcements</h3>
                @can('announcements.manage')
                <a href="{{ route('announcements.create') }}"
                   class="text-xs text-primary font-bold hover:underline flex items-center gap-1">
                    <span class="material-symbols-outlined" style="font-size:14px">add</span> New
                </a>
                @endcan
            </div>
            <div class="space-y-3">
                @forelse($recentAnnouncements as $ann)
                <div class="flex items-start gap-3 p-3 rounded-lg bg-slate-50 border border-slate-100">
                    @php
                    $pColor = ['urgent'=>'red','high'=>'orange','normal'=>'blue','low'=>'slate'][$ann->priority] ?? 'blue';
                    @endphp
                    <div class="size-8 rounded-lg bg-{{ $pColor }}-100 text-{{ $pColor }}-600 flex items-center justify-center flex-shrink-0 mt-0.5">
                        <span class="material-symbols-outlined" style="font-size:15px">campaign</span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-900 truncate">{{ $ann->title }}</p>
                        <p class="text-xs text-slate-500">{{ $ann->audience }} • {{ $ann->published_at?->diffForHumans() }}</p>
                    </div>
                </div>
                @empty
                <p class="text-sm text-slate-400 text-center py-4">No announcements yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
