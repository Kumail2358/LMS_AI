{{-- Reusable sidebar nav links --}}
@auth
@php $role = auth()->user()->role?->slug; @endphp

@php
    $navItems = match($role) {
        'admin' => [
            ['route'=>'dashboard',        'icon'=>'dashboard',         'label'=>'Dashboard'],
            ['route'=>'admin.users',      'icon'=>'group',             'label'=>'Users'],
            ['route'=>'admin.admissions', 'icon'=>'how_to_reg',        'label'=>'Admissions'],
            ['route'=>'admin.academic-years','icon'=>'calendar_today', 'label'=>'Academic Years'],
            ['route'=>'admin.grade-levels','icon'=>'stairs',           'label'=>'Grade Levels'],
            ['route'=>'admin.departments','icon'=>'domain',            'label'=>'Departments'],
            ['route'=>'admin.subjects',   'icon'=>'menu_book',         'label'=>'Subjects'],
            ['route'=>'admin.class-sections','icon'=>'groups',         'label'=>'Class Sections'],
            ['route'=>'admin.courses',    'icon'=>'co_present',        'label'=>'Courses'],
            ['route'=>'admin.fee-types',  'icon'=>'receipt',           'label'=>'Fee Types'],
            ['route'=>'admin.fees',       'icon'=>'account_balance_wallet','label'=>'Fee Management'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar',     'icon'=>'event',  'label'=>'Calendar'],
            ['route'=>'communications.inbox',        'icon'=>'mail',   'label'=>'Messages'],
            ['route'=>'admin.institution','icon'=>'settings',          'label'=>'Settings'],
        ],
        'teacher' => [
            ['route'=>'dashboard',           'icon'=>'dashboard',      'label'=>'Dashboard'],
            ['route'=>'teacher.courses',     'icon'=>'menu_book',      'label'=>'My Courses'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar',     'icon'=>'event',  'label'=>'Calendar'],
            ['route'=>'communications.inbox',        'icon'=>'mail',   'label'=>'Messages'],
            ['route'=>'profile',             'icon'=>'person',         'label'=>'Profile'],
        ],
        'student' => [
            ['route'=>'dashboard',           'icon'=>'dashboard',      'label'=>'Dashboard'],
            ['route'=>'student.progress',    'icon'=>'trending_up',    'label'=>'Academic Progress'],
            ['route'=>'student.assignments', 'icon'=>'assignment',     'label'=>'Assignments'],
            ['route'=>'student.attendance',  'icon'=>'fact_check',     'label'=>'Attendance'],
            ['route'=>'student.grades',      'icon'=>'grade',          'label'=>'Grades'],
            ['route'=>'fees.index',          'icon'=>'account_balance_wallet','label'=>'Fees'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar','icon'=>'event',       'label'=>'Calendar'],
            ['route'=>'communications.inbox','icon'=>'mail',           'label'=>'Messages'],
            ['route'=>'profile',             'icon'=>'person',         'label'=>'Profile'],
        ],
        'parent' => [
            ['route'=>'dashboard',           'icon'=>'dashboard',      'label'=>'Dashboard'],
            ['route'=>'fees.index',          'icon'=>'account_balance_wallet','label'=>'Fee Management'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar','icon'=>'event',       'label'=>'Calendar'],
            ['route'=>'communications.inbox','icon'=>'mail',           'label'=>'Messages'],
            ['route'=>'profile',             'icon'=>'person',         'label'=>'Profile'],
        ],
        default => [
            ['route'=>'dashboard', 'icon'=>'dashboard', 'label'=>'Dashboard'],
        ],
    };
@endphp

@foreach($navItems as $item)
@php $isActive = request()->routeIs($item['route'].'*'); @endphp
<a href="{{ route($item['route']) }}"
   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors
          {{ $isActive ? 'bg-white/15 text-white' : 'text-white/70 hover:text-white hover:bg-white/10' }}">
    <span class="material-symbols-outlined flex-shrink-0 {{ $isActive ? 'fill-icon' : '' }}">{{ $item['icon'] }}</span>
    <span class="sidebar-label truncate">{{ $item['label'] }}</span>
    @if($isActive)
    <span class="ml-auto size-1.5 rounded-full bg-white flex-shrink-0"></span>
    @endif
</a>
@endforeach
@endauth
