{{-- Reusable sidebar nav links --}}
@auth
@php $role = auth()->user()->isOfficeStaff() ? 'office' : auth()->user()->role?->slug; @endphp

@php
    $navItems = match($role) {
        'office' => [
            ['route'=>'dashboard',        'icon'=>'dashboard',         'label'=>'Dashboard'],
            ['can'=>'users.manage', 'route'=>'admin.users',      'icon'=>'group',             'label'=>'Users'],
            ['can'=>'students.view', 'route'=>'admin.students', 'icon'=>'school', 'label'=>'Students'],
            ['can'=>'admissions.manage', 'route'=>'admin.admissions', 'icon'=>'how_to_reg',        'label'=>'Admissions'],
            ['can'=>'certificates.manage', 'route'=>'admin.certificates', 'icon'=>'workspace_premium', 'label'=>'Certificates'],
            ['can'=>'academics.manage', 'route'=>'admin.academic-years','icon'=>'calendar_today', 'label'=>'Academic Years'],
            ['can'=>'academics.manage', 'route'=>'admin.grade-levels','icon'=>'stairs',           'label'=>'Grade Levels'],
            ['can'=>'academics.manage', 'route'=>'admin.departments','icon'=>'domain',            'label'=>'Departments'],
            ['can'=>'academics.manage', 'route'=>'admin.subjects',   'icon'=>'menu_book',         'label'=>'Subjects'],
            ['can'=>'academics.manage', 'route'=>'admin.class-sections','icon'=>'groups',         'label'=>'Class Sections'],
            ['can'=>'academics.manage', 'route'=>'admin.courses',    'icon'=>'co_present',        'label'=>'Courses'],
            ['can'=>'attendance.manage', 'route'=>'attendance', 'icon'=>'fact_check', 'label'=>'Attendance'],
            ['can'=>'staff.manage', 'route'=>'admin.staff-attendance', 'icon'=>'badge', 'label'=>'Staff Attendance'],
            ['can'=>'staff.manage', 'route'=>'admin.staff-leave', 'icon'=>'event_busy', 'label'=>'Staff Leave'],
            ['can'=>'academics.manage', 'feature'=>'teaching-plan', 'route'=>'teaching-plan', 'icon'=>'checklist', 'label'=>'Teaching Plan'],
            ['can'=>'academics.manage', 'feature'=>'quizzes', 'route'=>'question-bank', 'icon'=>'library_books', 'label'=>'Question Bank'],
            ['can'=>'academics.manage', 'feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
            ['can'=>'academics.manage', 'feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
            ['can'=>'academics.manage', 'route'=>'admin.timetable', 'icon'=>'calendar_view_week', 'label'=>'Timetable'],
            ['can'=>'exams.manage', 'route'=>'admin.exams', 'icon'=>'history_edu', 'label'=>'Exams'],
            ['can'=>'fees.manage', 'route'=>'admin.fee-checkout', 'icon'=>'point_of_sale', 'label'=>'Fee Checkout'],
            ['can'=>'fees.view', 'route'=>'admin.fees.sheet', 'icon'=>'table_view', 'label'=>'Class Fee Sheet'],
            ['can'=>'fees.view', 'route'=>'admin.fees.day-book', 'icon'=>'menu_book', 'label'=>'Day Book'],
            ['can'=>'fees.manage', 'route'=>'admin.fee-types',  'icon'=>'receipt',           'label'=>'Fee Types'],
            ['can'=>'fees.view', 'route'=>'admin.fees',       'icon'=>'account_balance_wallet','label'=>'Fee Management'],
            ['can'=>'payroll.manage', 'route'=>'admin.payroll', 'icon'=>'payments', 'label'=>'Payroll'],
            ['can'=>'expenses.manage', 'route'=>'admin.expenses', 'icon'=>'receipt_long', 'label'=>'Expenses'],
            ['can'=>'finance.view', 'route'=>'admin.finance', 'icon'=>'monitoring', 'label'=>'Income and Expenses'],
            ['can'=>'reports.view', 'feature'=>'ai-reports', 'route'=>'admin.reports', 'icon'=>'insights', 'label'=>'School Report'],
            ['can'=>'messages.manage', 'route'=>'admin.messages', 'icon'=>'sms', 'label'=>'Parent Messages'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar',     'icon'=>'event',  'label'=>'Calendar'],
            ['route'=>'communications.inbox',        'icon'=>'mail',   'label'=>'Messages'],
            ['route'=>'my-leave', 'icon'=>'beach_access', 'label'=>'My Leave'],
            ['route'=>'payslips', 'icon'=>'request_quote', 'label'=>'My Payslips'],
            ['can'=>'settings.manage', 'route'=>'admin.campuses', 'icon'=>'location_city', 'label'=>'Campuses'],
            ['can'=>'settings.manage', 'feature'=>'ai-reports', 'route'=>'admin.ai-usage', 'icon'=>'auto_awesome', 'label'=>'AI Usage'],
            ['role'=>'admin', 'route'=>'admin.roles', 'icon'=>'admin_panel_settings', 'label'=>'Roles'],
            ['can'=>'settings.manage', 'route'=>'admin.institution','icon'=>'settings',          'label'=>'Settings'],
        ],
        'teacher' => [
            ['route'=>'dashboard',           'icon'=>'dashboard',      'label'=>'Dashboard'],
            ['route'=>'teacher.courses',     'icon'=>'menu_book',      'label'=>'My Courses'],
            ['route'=>'attendance',          'icon'=>'fact_check',     'label'=>'Class Attendance'],
            ['feature'=>'teaching-plan', 'route'=>'teaching-plan', 'icon'=>'checklist', 'label'=>'Teaching Plan'],
            ['feature'=>'quizzes', 'route'=>'question-bank', 'icon'=>'library_books', 'label'=>'Question Bank'],
            ['feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
            ['feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
            ['route'=>'timetable',           'icon'=>'calendar_view_week', 'label'=>'Timetable'],
            ['route'=>'exams',               'icon'=>'history_edu',    'label'=>'Exams'],
            ['route'=>'my-leave',            'icon'=>'beach_access',   'label'=>'My Leave'],
            ['route'=>'payslips', 'icon'=>'request_quote', 'label'=>'My Payslips'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar',     'icon'=>'event',  'label'=>'Calendar'],
            ['route'=>'communications.inbox',        'icon'=>'mail',   'label'=>'Messages'],
            ['route'=>'profile',             'icon'=>'person',         'label'=>'Profile'],
        ],
        'student' => [
            ['route'=>'dashboard',           'icon'=>'dashboard',      'label'=>'Dashboard'],
            ['route'=>'student.progress',    'icon'=>'trending_up',    'label'=>'Academic Progress'],
            ['feature'=>'homework', 'route'=>'student.assignments', 'icon'=>'assignment',     'label'=>'Assignments'],
            ['route'=>'student.attendance',  'icon'=>'fact_check',     'label'=>'Attendance'],
            ['route'=>'student.grades',      'icon'=>'grade',          'label'=>'Grades'],
            ['feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
            ['feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
            ['route'=>'timetable',           'icon'=>'calendar_view_week', 'label'=>'Timetable'],
            ['route'=>'exams',               'icon'=>'history_edu',    'label'=>'Exams'],
            ['route'=>'fees.index',          'icon'=>'account_balance_wallet','label'=>'Fees'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar','icon'=>'event',       'label'=>'Calendar'],
            ['route'=>'communications.inbox','icon'=>'mail',           'label'=>'Messages'],
            ['route'=>'profile',             'icon'=>'person',         'label'=>'Profile'],
        ],
        'parent' => [
            ['route'=>'dashboard',           'icon'=>'dashboard',      'label'=>'Dashboard'],
            ['route'=>'fees.index',          'icon'=>'account_balance_wallet','label'=>'Fee Management'],
            ['feature'=>'homework', 'route'=>'homework', 'icon'=>'assignment', 'label'=>'Homework'],
            ['feature'=>'quizzes', 'route'=>'quizzes', 'icon'=>'quiz', 'label'=>'Quizzes'],
            ['feature'=>'diary', 'route'=>'diary', 'icon'=>'auto_stories', 'label'=>'Class Diary'],
            ['route'=>'timetable',           'icon'=>'calendar_view_week', 'label'=>'Timetable'],
            ['route'=>'exams',               'icon'=>'history_edu',    'label'=>'Exams'],
            ['route'=>'communications.announcements','icon'=>'campaign','label'=>'Announcements'],
            ['route'=>'communications.calendar','icon'=>'event',       'label'=>'Calendar'],
            ['route'=>'communications.inbox','icon'=>'mail',           'label'=>'Messages'],
            ['route'=>'profile',             'icon'=>'person',         'label'=>'Profile'],
        ],
        default => [
            ['route'=>'dashboard', 'icon'=>'dashboard', 'label'=>'Dashboard'],
        ],
    };
    $navItems[] = ['route'=>'offline', 'icon'=>'cloud_off', 'label'=>'Offline Work'];
@endphp

@foreach($navItems as $item)
@continue(isset($item['can']) && auth()->user()->cannot($item['can']))
@continue(isset($item['feature']) && auth()->user()->cannot('feature', $item['feature']))
@continue(isset($item['role']) && !auth()->user()->hasRole($item['role']))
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
