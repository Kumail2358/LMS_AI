{{-- Sidebar links, in groups that fold. Included twice: for computers and for phones. --}}
@auth
@php
    $role = auth()->user()->isOfficeStaff() ? 'office' : auth()->user()->role?->slug;

    // Group name => links. Links under '' stand alone, without a heading.
    $navGroups = match($role) {
        'office' => [
            '' => [
                ['route'=>'dashboard', 'icon'=>'dashboard', 'label'=>'Dashboard'],
            ],
            'Students' => [
                ['can'=>'students.view', 'route'=>'admin.students', 'icon'=>'school', 'label'=>'Students'],
                ['can'=>'admissions.manage', 'route'=>'admin.admissions', 'icon'=>'how_to_reg', 'label'=>'Admissions'],
                ['can'=>'attendance.manage', 'route'=>'attendance', 'icon'=>'fact_check', 'label'=>'Attendance'],
                ['can'=>'certificates.manage', 'route'=>'admin.certificates', 'icon'=>'workspace_premium', 'label'=>'Certificates'],
            ],
            'Fees' => [
                ['can'=>'fees.manage', 'route'=>'admin.fee-checkout', 'icon'=>'point_of_sale', 'label'=>'Fee Checkout'],
                ['can'=>'fees.view', 'route'=>'admin.fees.sheet', 'icon'=>'table_view', 'label'=>'Class Fee Sheet'],
                ['can'=>'fees.view', 'route'=>'admin.fees.day-book', 'icon'=>'menu_book', 'label'=>'Day Book'],
                ['can'=>'fees.view', 'route'=>'admin.fees', 'icon'=>'account_balance_wallet','label'=>'Fee Management'],
                ['can'=>'fees.manage', 'route'=>'admin.fee-types', 'icon'=>'receipt', 'label'=>'Fee Types'],
            ],
            'Teaching and Exams' => [
                ['can'=>'academics.manage', 'route'=>'admin.timetable', 'icon'=>'calendar_view_week', 'label'=>'Timetable'],
                ['can'=>'academics.manage', 'feature'=>'teaching-plan', 'route'=>'teaching-plan', 'icon'=>'checklist', 'label'=>'Teaching Plan'],
                ['can'=>'academics.manage', 'feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
                ['can'=>'academics.manage', 'feature'=>'quizzes', 'route'=>'question-bank', 'icon'=>'library_books', 'label'=>'Question Bank'],
                ['can'=>'academics.manage', 'feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
                ['can'=>'exams.manage', 'route'=>'admin.exams', 'icon'=>'history_edu', 'label'=>'Exams'],
            ],
            'Classes and Subjects' => [
                ['can'=>'academics.manage', 'route'=>'admin.academic-years','icon'=>'calendar_today', 'label'=>'Academic Years'],
                ['can'=>'academics.manage', 'route'=>'admin.grade-levels','icon'=>'stairs', 'label'=>'Grade Levels'],
                ['can'=>'academics.manage', 'route'=>'admin.class-sections','icon'=>'groups', 'label'=>'Class Sections'],
                ['can'=>'academics.manage', 'route'=>'admin.departments','icon'=>'domain', 'label'=>'Departments'],
                ['can'=>'academics.manage', 'route'=>'admin.subjects', 'icon'=>'menu_book', 'label'=>'Subjects'],
                ['can'=>'academics.manage', 'route'=>'admin.courses', 'icon'=>'co_present', 'label'=>'Courses'],
            ],
            'Staff' => [
                ['can'=>'staff.manage', 'route'=>'admin.staff-attendance', 'icon'=>'badge', 'label'=>'Staff Attendance'],
                ['can'=>'staff.manage', 'route'=>'admin.staff-leave', 'icon'=>'event_busy', 'label'=>'Staff Leave'],
                ['can'=>'payroll.manage', 'route'=>'admin.payroll', 'icon'=>'payments', 'label'=>'Payroll'],
            ],
            'Accounts and Reports' => [
                ['can'=>'expenses.manage', 'route'=>'admin.expenses', 'icon'=>'receipt_long', 'label'=>'Expenses'],
                ['can'=>'finance.view', 'route'=>'admin.finance', 'icon'=>'monitoring', 'label'=>'Income and Expenses'],
                ['can'=>'reports.view', 'feature'=>'ai-reports', 'route'=>'admin.reports', 'icon'=>'insights', 'label'=>'School Report'],
            ],
            'Communication' => [
                ['can'=>'messages.manage', 'route'=>'admin.messages', 'icon'=>'sms', 'label'=>'Parent Messages'],
                ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
                ['route'=>'communications.calendar', 'icon'=>'event', 'label'=>'Calendar'],
                ['route'=>'communications.inbox', 'icon'=>'mail', 'label'=>'Messages'],
            ],
            'My Work' => [
                ['route'=>'my-leave', 'icon'=>'beach_access', 'label'=>'My Leave'],
                ['route'=>'payslips', 'icon'=>'request_quote', 'label'=>'My Payslips'],
            ],
            'Administration' => [
                ['can'=>'users.manage', 'route'=>'admin.users', 'icon'=>'group', 'label'=>'Users'],
                ['role'=>'admin', 'route'=>'admin.roles', 'icon'=>'admin_panel_settings', 'label'=>'Roles'],
                ['can'=>'settings.manage', 'route'=>'admin.campuses', 'icon'=>'location_city', 'label'=>'Campuses'],
                ['can'=>'settings.manage', 'feature'=>'ai-reports', 'route'=>'admin.ai-usage', 'icon'=>'auto_awesome', 'label'=>'AI Usage'],
                ['can'=>'settings.manage', 'route'=>'admin.institution','icon'=>'settings', 'label'=>'Settings'],
            ],
        ],
        'teacher' => [
            '' => [
                ['route'=>'dashboard', 'icon'=>'dashboard', 'label'=>'Dashboard'],
            ],
            'My Classes' => [
                ['route'=>'teacher.courses', 'icon'=>'menu_book', 'label'=>'My Courses'],
                ['route'=>'attendance', 'icon'=>'fact_check', 'label'=>'Class Attendance'],
                ['route'=>'timetable', 'icon'=>'calendar_view_week', 'label'=>'Timetable'],
                ['feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
            ],
            'Teaching and Exams' => [
                ['feature'=>'teaching-plan', 'route'=>'teaching-plan', 'icon'=>'checklist', 'label'=>'Teaching Plan'],
                ['feature'=>'quizzes', 'route'=>'question-bank', 'icon'=>'library_books', 'label'=>'Question Bank'],
                ['feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
                ['route'=>'exams', 'icon'=>'history_edu', 'label'=>'Exams'],
            ],
            'Communication' => [
                ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
                ['route'=>'communications.calendar', 'icon'=>'event', 'label'=>'Calendar'],
                ['route'=>'communications.inbox', 'icon'=>'mail', 'label'=>'Messages'],
            ],
            'My Account' => [
                ['route'=>'my-leave', 'icon'=>'beach_access', 'label'=>'My Leave'],
                ['route'=>'payslips', 'icon'=>'request_quote', 'label'=>'My Payslips'],
                ['route'=>'profile', 'icon'=>'person', 'label'=>'Profile'],
            ],
        ],
        'student' => [
            '' => [
                ['route'=>'dashboard', 'icon'=>'dashboard', 'label'=>'Dashboard'],
            ],
            'My Classes' => [
                ['route'=>'timetable', 'icon'=>'calendar_view_week', 'label'=>'Timetable'],
                ['feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
                ['feature'=>'homework', 'route'=>'student.assignments', 'icon'=>'assignment', 'label'=>'Assignments'],
                ['route'=>'student.attendance', 'icon'=>'fact_check', 'label'=>'Attendance'],
            ],
            'Exams and Results' => [
                ['feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
                ['route'=>'exams', 'icon'=>'history_edu', 'label'=>'Exams'],
                ['route'=>'student.grades', 'icon'=>'grade', 'label'=>'Grades'],
                ['route'=>'student.progress', 'icon'=>'trending_up', 'label'=>'Academic Progress'],
            ],
            'Communication' => [
                ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
                ['route'=>'communications.calendar','icon'=>'event', 'label'=>'Calendar'],
                ['route'=>'communications.inbox','icon'=>'mail', 'label'=>'Messages'],
            ],
            'Fees and Profile' => [
                ['route'=>'fees.index', 'icon'=>'account_balance_wallet','label'=>'Fees'],
                ['route'=>'profile', 'icon'=>'person', 'label'=>'Profile'],
            ],
        ],
        'parent' => [
            '' => [
                ['route'=>'dashboard', 'icon'=>'dashboard', 'label'=>'Dashboard'],
            ],
            'Fees and Profile' => [
                ['route'=>'fees.index', 'icon'=>'account_balance_wallet','label'=>'Fee Management'],
                ['route'=>'profile', 'icon'=>'person', 'label'=>'Profile'],
            ],
            'Classes and Exams' => [
                ['route'=>'timetable', 'icon'=>'calendar_view_week', 'label'=>'Timetable'],
                ['feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
                ['feature'=>'homework', 'route'=>'homework', 'icon'=>'assignment', 'label'=>'Homework'],
                ['feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
                ['route'=>'exams', 'icon'=>'history_edu', 'label'=>'Exams'],
            ],
            'Communication' => [
                ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
                ['route'=>'communications.calendar','icon'=>'event', 'label'=>'Calendar'],
                ['route'=>'communications.inbox','icon'=>'mail', 'label'=>'Messages'],
            ],
        ],
        default => [
            '' => [
                ['route'=>'dashboard', 'icon'=>'dashboard', 'label'=>'Dashboard'],
            ],
        ],
    };

    $user = auth()->user();
    $navGroups = collect($navGroups)->map(fn ($items) => collect($items)->filter(fn ($item) =>
        (!isset($item['can']) || $user->can($item['can']))
        && (!isset($item['feature']) || $user->can('feature', $item['feature']))
        && (!isset($item['role']) || $user->hasRole($item['role']))
    ))->filter->isNotEmpty();

    // The closest match only, so that the Day Book (admin.fees.day-book) doesn't also mark Fee Management (admin.fees).
    $routes = $navGroups->flatten(1)->pluck('route')->push('offline');
    $activeRoute = $routes->filter(fn ($route) => request()->routeIs("{$route}*"))->sortByDesc(fn ($route) => strlen($route))->first();

    // A short menu starts open. A long one starts folded, except the group of the page you are on.
    $startsOpen = $routes->count() <= 20;
@endphp

@foreach($navGroups as $group => $items)
@if($group === '')
    @each('layouts._sidebar-link', $items->map(fn ($item) => $item + ['active' => $item['route'] === $activeRoute]), 'item')
@else
@php $isCurrent = $items->contains('route', $activeRoute); @endphp
<details class="group" data-nav-group="{{ $group }}" @if($isCurrent) data-current @endif @if($isCurrent || $startsOpen) open @endif>
    <summary class="flex items-center gap-3 px-3 py-2.5 rounded-lg cursor-pointer list-none [&::-webkit-details-marker]:hidden text-xs font-semibold uppercase tracking-wider text-white/70 hover:text-white hover:bg-white/10 transition-colors">
        <span class="sidebar-label truncate">{{ $group }}</span>
        <span class="material-symbols-outlined ml-auto flex-shrink-0 transition-transform group-open:rotate-180" aria-hidden="true">expand_more</span>
    </summary>
    <div class="space-y-1 pt-1 pb-2">
        @each('layouts._sidebar-link', $items->map(fn ($item) => $item + ['active' => $item['route'] === $activeRoute]), 'item')
    </div>
</details>
@endif
@endforeach
@include('layouts._sidebar-link', ['item' => ['route'=>'offline', 'icon'=>'cloud_off', 'label'=>'Offline Work', 'active' => $activeRoute === 'offline']])

{{-- Keep the groups the way this person left them, on this device. The group of the current page is always open. --}}
<script>
    (nav => {
        const key = 'sidebar-groups-{{ $user->id }}';
        const read = () => { try { return JSON.parse(localStorage.getItem(key)) || {}; } catch { return {}; } };
        const saved = read();
        nav.querySelectorAll('[data-nav-group]').forEach(group => {
            const name = group.dataset.navGroup;
            if (name in saved && !('current' in group.dataset)) group.open = saved[name];
            // A click comes before the group changes. The "toggle" event would also fire as the page loads.
            group.querySelector('summary').addEventListener('click', () => {
                try { localStorage.setItem(key, JSON.stringify({ ...read(), [name]: !group.open })); } catch {}
            });
        });
    })(document.currentScript.parentElement);
</script>
@endauth
