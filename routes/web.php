<?php

use App\Http\Controllers\Admin\AcademicSetupController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AiUsageController;
use App\Http\Controllers\Admin\CampusController;
use App\Http\Controllers\Admin\CertificateController;
use App\Http\Controllers\Admin\CertificateTemplateController;
use App\Http\Controllers\Admin\ChallanController;
use App\Http\Controllers\Admin\BookReceiptController;
use App\Http\Controllers\Admin\CheckoutController;
use App\Http\Controllers\Admin\ClassFeeSheetController;
use App\Http\Controllers\Admin\ClassSummaryController;
use App\Http\Controllers\Admin\DayBookController;
use App\Http\Controllers\Admin\YearSummaryController;
use App\Http\Controllers\Admin\DefaulterController;
use App\Http\Controllers\Admin\ExamController as AdminExamController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\FinanceReportController;
use App\Http\Controllers\Admin\MessageController;
use App\Http\Controllers\Admin\OfflinePaymentController;
use App\Http\Controllers\Admin\OnlinePaymentController;
use App\Http\Controllers\Admin\OptionalFeeController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\TimetableController as AdminTimetableController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SalaryController;
use App\Http\Controllers\Admin\SchoolReportController;
use App\Http\Controllers\Admin\StaffAttendanceController;
use App\Http\Controllers\Admin\StaffDeviceController;
use App\Http\Controllers\Admin\StaffLeaveController;
use App\Http\Controllers\Admin\OfficeSheetImportController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\ScholarshipController;
use App\Http\Controllers\Admin\StudentProfileController;
use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\CertificateCheckController;
use App\Http\Controllers\ClassRegisterController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiaryController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\HomeworkController;
use App\Http\Controllers\LessonPlanController;
use App\Http\Controllers\MyLeaveController;
use App\Http\Controllers\MyPayslipController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\QuestionBankController;
use App\Http\Controllers\QuestionDraftController;
use App\Http\Controllers\QuizAttemptController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentRecordController;
use App\Http\Controllers\SyllabusController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TeachingPlanController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// ── Public ─────────────────────────────────────────────────────────────────────

Route::get('/', fn() => redirect()->route('login'))->name('home');

// Authentication. The names after the limits keep one page's visits from counting against another's.
Route::middleware('guest')->group(function () {
    Route::get('/login',    [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login',   [AuthController::class, 'login'])->middleware('throttle:login')->name('login.post');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password',[AuthController::class, 'sendResetLink'])->middleware('throttle:6,1,forgot')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:30,1,reset')->name('password.update');
    Route::get('/invitation/{token}', [AuthController::class, 'showResetForm'])->name('invitation.accept');
    Route::post('/invitation', [AuthController::class, 'acceptInvitation'])->middleware('throttle:30,1,invitation')->name('invitation.store');
});

Route::view('/install', 'install')->name('install');

// Public admission portal
Route::get('/apply',                              [AdmissionController::class, 'create'])->name('admissions.apply');
Route::post('/apply/step1',                       [AdmissionController::class, 'storeStep1'])->middleware('throttle:30,1,apply')->name('admissions.step1');
Route::get('/apply/{admission}/step2',            [AdmissionController::class, 'step2'])->name('admissions.step2');
Route::post('/apply/{admission}/step2',           [AdmissionController::class, 'storeStep2'])->middleware('throttle:30,1,apply')->name('admissions.step2.post');
Route::get('/apply/{admission}/step3',            [AdmissionController::class, 'step3'])->name('admissions.step3');
Route::post('/apply/{admission}/step3',           [AdmissionController::class, 'storeStep3'])->middleware('throttle:30,1,apply')->name('admissions.step3.post');
Route::get('/apply/{admission}/submitted',        [AdmissionController::class, 'submitted'])->name('admissions.submitted');

// The address in the QR code on a printed certificate
Route::get('/certificate-check/{token}', CertificateCheckController::class)->middleware('throttle:60,1,certificate')->name('certificates.check');

// ── Authenticated ───────────────────────────────────────────────────────────────

Route::middleware(['auth'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard (role-based)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profile
    Route::get('/profile',           [AuthController::class, 'showProfile'])->name('profile');
    Route::put('/profile',           [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password',  [AuthController::class, 'changePassword'])->name('profile.password');

    // ── Working without internet: who may do what is checked in the controller ──

    Route::prefix('offline')->name('offline')->group(function () {
        Route::get('/',       [OfflineController::class, 'show']);
        Route::get('/status', [OfflineController::class, 'status'])->name('.status');
        Route::get('/pack',   [OfflineController::class, 'pack'])->name('.pack');
        Route::post('/registers/{section}',       [OfflineController::class, 'saveRegister'])->name('.register');
        Route::post('/diary/{course}',            [OfflineController::class, 'saveDiary'])->middleware("can:feature,'diary'")->name('.diary');
        Route::post('/marks/{paper}/{section}',   [OfflineController::class, 'saveMarks'])->name('.marks')->withoutScopedBindings();
        Route::middleware('can:fees.manage')->group(function () {
            Route::post('/counter',  [OfflineController::class, 'chooseCounter'])->name('.counter');
            Route::post('/payments', [OfflineController::class, 'savePayment'])->name('.payment');
        });
    });

    // ── Communications (all roles) ────────────────────────────────────────────

    Route::prefix('communications')->name('communications.')->group(function () {
        Route::get('/announcements',              [CommunicationController::class, 'announcements'])->name('announcements');
        Route::get('/announcements/{announcement}',[CommunicationController::class, 'showAnnouncement'])->name('announcements.show');
        Route::get('/inbox',                      [CommunicationController::class, 'inbox'])->name('inbox');
        Route::get('/inbox/{message}',            [CommunicationController::class, 'showMessage'])->name('inbox.show');
        Route::get('/compose',                    [CommunicationController::class, 'compose'])->name('compose');
        Route::post('/compose',                   [CommunicationController::class, 'sendMessage'])->name('message.send');
        Route::get('/notifications',              [CommunicationController::class, 'notifications'])->name('notifications');
        Route::get('/calendar',                   [CommunicationController::class, 'calendar'])->name('calendar');
    });

    Route::middleware('can:announcements.manage')->group(function () {
        Route::get('/announcements/create',             [CommunicationController::class, 'createAnnouncement'])->name('announcements.create');
        Route::post('/announcements',                   [CommunicationController::class, 'storeAnnouncement'])->name('announcements.store');
        Route::get('/announcements/{announcement}/edit',[CommunicationController::class, 'editAnnouncement'])->name('announcements.edit');
        Route::put('/announcements/{announcement}',     [CommunicationController::class, 'updateAnnouncement'])->name('announcements.update');
        Route::delete('/announcements/{announcement}',  [CommunicationController::class, 'deleteAnnouncement'])->name('announcements.delete');
        Route::post('/events',                          [CommunicationController::class, 'storeEvent'])->name('events.store');
    });

    // ── Daily class register: class teachers and office staff, checked in the controller ──

    Route::prefix('class-attendance')->group(function () {
        Route::get('/',                 [ClassRegisterController::class, 'index'])->name('attendance');
        Route::get('/{section}',        [ClassRegisterController::class, 'show'])->name('attendance.register');
        Route::post('/{section}',       [ClassRegisterController::class, 'save'])->name('attendance.save');
        Route::get('/{section}/month',  [ClassRegisterController::class, 'month'])->name('attendance.month');
    });

    // ── Exams: marks, date sheets and report cards ─────────────────────────────

    Route::prefix('exams')->group(function () {
        Route::get('/',                                             [ExamController::class, 'index'])->name('exams');
        Route::get('/{exam}/papers/{paper}/sections/{section}',     [ExamController::class, 'marks'])->name('exams.marks')->withoutScopedBindings();
        Route::post('/{exam}/papers/{paper}/sections/{section}',    [ExamController::class, 'saveMarks'])->name('exams.marks.save')->withoutScopedBindings();
        Route::get('/{exam}/sections/{section}/cards',              [ExamController::class, 'sectionCards'])->name('exams.cards');
        Route::get('/{exam}/students/{student}/card',               [ExamController::class, 'studentCard'])->name('exams.card');
    });

    Route::get('/timetable', TimetableController::class)->name('timetable');

    // ── Class diary: each role gets its own page, chosen in the controller ─────

    Route::middleware("can:feature,'diary'")->group(function () {
        Route::get('/diary',  [DiaryController::class, 'index'])->name('diary');
        Route::post('/diary', [DiaryController::class, 'save'])->name('diary.save');
    });

    // ── Teaching plan: teachers for their own courses, the office for all ───────

    Route::middleware("can:feature,'teaching-plan'")->prefix('teaching-plan')->group(function () {
        Route::get('/',                                   [TeachingPlanController::class, 'index'])->name('teaching-plan');
        Route::get('/syllabus/{subject}/{gradeLevel}',    [SyllabusController::class, 'edit'])->name('teaching-plan.syllabus')->withoutScopedBindings();
        Route::put('/syllabus/{subject}/{gradeLevel}',    [SyllabusController::class, 'update'])->name('teaching-plan.syllabus.update')->withoutScopedBindings();

        Route::middleware("can:feature,'ai-lessons'")->prefix('lessons/{subject}/{gradeLevel}')->whereNumber('lesson')->group(function () {
            Route::get('/',                [LessonPlanController::class, 'index'])->name('lesson-plans');
            Route::post('/',               [LessonPlanController::class, 'store'])->middleware('throttle:ai')->name('lesson-plans.store');
            Route::get('/{lesson}',        [LessonPlanController::class, 'edit'])->name('lesson-plans.edit');
            Route::put('/{lesson}',        [LessonPlanController::class, 'update'])->name('lesson-plans.update');
            Route::delete('/{lesson}',     [LessonPlanController::class, 'destroy'])->name('lesson-plans.destroy');
            Route::get('/{lesson}/print',  [LessonPlanController::class, 'print'])->name('lesson-plans.print');
            Route::get('/{lesson}/slides', [LessonPlanController::class, 'slides'])->name('lesson-plans.slides');
        });

        Route::get('/{course}',                           [TeachingPlanController::class, 'show'])->name('teaching-plan.show');
        Route::put('/{course}',                           [TeachingPlanController::class, 'update'])->name('teaching-plan.update');
    });

    // ── Question bank and quizzes: who may do what is checked in the controllers ──

    Route::middleware("can:feature,'quizzes'")->group(function () {
        Route::get('/question-bank', [QuestionBankController::class, 'index'])->name('question-bank');
        Route::prefix('question-bank/{subject}/{gradeLevel}')->name('question-bank.')->withoutScopedBindings()->group(function () {
            Route::get('/',                 [QuestionBankController::class, 'show'])->name('show');
            Route::post('/',                [QuestionBankController::class, 'store'])->name('store');
            Route::get('/new',              [QuestionBankController::class, 'create'])->name('create');
            Route::middleware("can:feature,'ai-questions'")->group(function () {
                Route::get('/drafts',                   [QuestionDraftController::class, 'index'])->name('drafts');
                Route::post('/drafts',                  [QuestionDraftController::class, 'store'])->middleware('throttle:ai')->name('drafts.store');
                Route::get('/drafts/{draft}',           [QuestionDraftController::class, 'edit'])->name('drafts.edit');
                Route::put('/drafts/{draft}',           [QuestionDraftController::class, 'update'])->name('drafts.update');
                Route::post('/drafts/{draft}/approve',  [QuestionDraftController::class, 'approve'])->name('drafts.approve');
                Route::delete('/drafts/{draft}',        [QuestionDraftController::class, 'destroy'])->name('drafts.destroy');
            });
            Route::get('/{question}/edit',  [QuestionBankController::class, 'edit'])->name('edit');
            Route::put('/{question}',       [QuestionBankController::class, 'update'])->name('update');
            Route::delete('/{question}',    [QuestionBankController::class, 'destroy'])->name('destroy');
        });

        Route::get('/quizzes',                    [QuizController::class, 'index'])->name('quizzes');
        Route::get('/quizzes/new',                [QuizController::class, 'create'])->name('quizzes.create');
        Route::post('/quizzes',                   [QuizController::class, 'store'])->name('quizzes.store');
        Route::get('/quizzes/{quiz}',             [QuizController::class, 'show'])->name('quizzes.show');
        Route::get('/quizzes/{quiz}/edit',        [QuizController::class, 'edit'])->name('quizzes.edit');
        Route::put('/quizzes/{quiz}',             [QuizController::class, 'update'])->name('quizzes.update');
        Route::delete('/quizzes/{quiz}',          [QuizController::class, 'destroy'])->name('quizzes.destroy');
        Route::post('/quizzes/{quiz}/questions',  [QuizController::class, 'addQuestions'])->name('quizzes.questions.add');
        Route::put('/quizzes/{quiz}/questions',   [QuizController::class, 'updateQuestions'])->name('quizzes.questions.update');
        Route::post('/quizzes/{quiz}/publish',    [QuizController::class, 'publish'])->name('quizzes.publish');

        Route::get('/quizzes/{quiz}/take',         [QuizAttemptController::class, 'take'])->name('quizzes.take');
        Route::post('/quizzes/{quiz}/take',        [QuizAttemptController::class, 'start'])->name('quizzes.start');
        Route::post('/quizzes/{quiz}/take/save',   [QuizAttemptController::class, 'save'])->name('quizzes.save');
        Route::post('/quizzes/{quiz}/take/finish', [QuizAttemptController::class, 'finish'])->name('quizzes.finish');
        Route::get('/quiz-attempts/{attempt}',     [QuizAttemptController::class, 'show'])->name('quiz-attempts.show');
        Route::put('/quiz-attempts/{attempt}',     [QuizAttemptController::class, 'mark'])->name('quiz-attempts.mark');
        Route::delete('/quiz-attempts/{attempt}',  [QuizAttemptController::class, 'destroy'])->name('quiz-attempts.destroy');
    });

    Route::get('/homework', HomeworkController::class)->middleware(['role:parent', "can:feature,'homework'"])->name('homework');

    // ── A member of staff's own attendance and leave, checked in the controller ──

    Route::get('/my-leave',                       [MyLeaveController::class, 'index'])->name('my-leave');
    Route::post('/my-leave',                      [MyLeaveController::class, 'store'])->name('my-leave.store');
    Route::post('/my-leave/{leaveRequest}/cancel', [MyLeaveController::class, 'cancel'])->name('my-leave.cancel');

    Route::get('/my-payslips',           [MyPayslipController::class, 'index'])->name('payslips');
    Route::get('/my-payslips/{payslip}', [MyPayslipController::class, 'show'])->name('payslips.show');

    // ── Student Module ────────────────────────────────────────────────────────

    Route::middleware('role:student')->prefix('student')->name('student.')->group(function () {
        Route::get('/progress',                    [StudentController::class, 'academicProgress'])->name('progress');
        Route::middleware("can:feature,'homework'")->group(function () {
            Route::get('/assignments',                 [StudentController::class, 'assignments'])->name('assignments');
            Route::post('/assignments/{assignment}/submit', [StudentController::class, 'submitAssignment'])->name('assignments.submit');
        });
        Route::get('/attendance',                  [StudentController::class, 'attendance'])->name('attendance');
        Route::get('/grades',                      [StudentController::class, 'grades'])->name('grades');
    });

    // ── Teacher Module ────────────────────────────────────────────────────────

    Route::middleware('role:teacher')->prefix('teacher')->name('teacher.')->scopeBindings()->group(function () {
        Route::get('/courses',                              [TeacherController::class, 'courses'])->name('courses');
        Route::get('/courses/{course}/students',            [TeacherController::class, 'courseStudents'])->name('course.students');
        Route::get('/courses/{course}/attendance',          [TeacherController::class, 'attendanceForm'])->name('attendance');
        Route::post('/courses/{course}/attendance',         [TeacherController::class, 'saveAttendance'])->name('attendance.save');
        Route::get('/courses/{course}/grades',              [TeacherController::class, 'gradesForm'])->name('grades');
        Route::post('/courses/{course}/grades',             [TeacherController::class, 'saveGrades'])->name('grades.save');
        Route::middleware("can:feature,'homework'")->group(function () {
            Route::get('/courses/{course}/assignments',         [TeacherController::class, 'assignments'])->name('assignments');
            Route::get('/courses/{course}/assignments/create',  [TeacherController::class, 'createAssignment'])->name('assignments.create');
            Route::post('/courses/{course}/assignments',        [TeacherController::class, 'storeAssignment'])->name('assignments.store');
            Route::get('/courses/{course}/assignments/{assignment}/edit',   [TeacherController::class, 'editAssignment'])->name('assignments.edit');
            Route::put('/courses/{course}/assignments/{assignment}',        [TeacherController::class, 'updateAssignment'])->name('assignments.update');
            Route::delete('/courses/{course}/assignments/{assignment}',     [TeacherController::class, 'deleteAssignment'])->name('assignments.delete');
            Route::get('/courses/{course}/assignments/{assignment}/submissions', [TeacherController::class, 'submissions'])->name('submissions');
            Route::post('/courses/{course}/assignments/{assignment}/submissions/{submission}/grade', [TeacherController::class, 'gradeSubmission'])->name('submissions.grade');
        });
    });

    // ── Fee Management ────────────────────────────────────────────────────────

    Route::prefix('fees')->name('fees.')->group(function () {
        Route::get('/',                     [FeeController::class, 'index'])->name('index');
        Route::get('/{student}',            [FeeController::class, 'index'])->name('student');
        Route::get('/invoice/{invoice}',    [FeeController::class, 'showInvoice'])->name('invoice');
        Route::get('/invoice/{invoice}/print', [FeeController::class, 'printInvoice'])->name('invoice.print');
        Route::get('/receipt/{payment}',    [FeeController::class, 'receipt'])->name('receipt');
        Route::post('/payment-methods',     [FeeController::class, 'addPaymentMethod'])->name('payment-method.store');
        Route::delete('/payment-methods/{method}', [FeeController::class, 'deletePaymentMethod'])->name('payment-method.delete');
    });

    // ── Student Digital Master Record ─────────────────────────────────────────

    Route::prefix('records')->name('records.')->group(function () {
        Route::get('/{student}',                              [StudentRecordController::class, 'show'])->name('show');
        Route::get('/{student}/print',                        [StudentRecordController::class, 'print'])->name('print');
    });

    Route::middleware('can:records.manage')->prefix('records')->name('records.admin.')->group(function () {
        Route::post('/{student}/extracurricular',             [StudentRecordController::class, 'addExtracurricular'])->name('extracurricular.store');
        Route::post('/{student}/disciplinary',                [StudentRecordController::class, 'addDisciplinary'])->name('disciplinary.store');
        Route::put('/{student}/year/{year}',                  [StudentRecordController::class, 'updateRecord'])->name('update');
    });

    // ── School Office ─────────────────────────────────────────────────────────
    // Admins hold every permission. Other office roles hold the ones their school gave them.

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:admissions.manage')->group(function () {
            Route::get('/admissions',                    [AdmissionController::class, 'index'])->name('admissions');
            Route::get('/admissions/create',             [AdmissionController::class, 'createByStaff'])->name('admissions.create');
            Route::post('/admissions',                   [AdmissionController::class, 'storeByStaff'])->name('admissions.store');
            Route::get('/admissions/{admission}',        [AdmissionController::class, 'show'])->name('admissions.show');
            Route::patch('/admissions/{admission}/status',[AdmissionController::class, 'updateStatus'])->name('admissions.status');
            Route::post('/admissions/{admission}/enroll', [AdmissionController::class, 'enroll'])->name('admissions.enroll');
            Route::get('/admissions/{admission}/documents/{document}', [AdmissionController::class, 'downloadDocument'])->scopeBindings()->name('admissions.document');
        });

        Route::get('/students', [StudentProfileController::class, 'index'])->middleware('can:students.view')->name('students');

        Route::middleware('can:students.manage')->group(function () {
            Route::get('/students/import',           [StudentImportController::class, 'create'])->name('students.import');
            Route::post('/students/import',          [StudentImportController::class, 'store'])->name('students.import.store');
            Route::get('/students/import/template',  [StudentImportController::class, 'template'])->name('students.import.template');
            // It also makes classes and bills, so it needs those permissions too.
            Route::middleware(['can:academics.manage', 'can:fees.manage'])->prefix('students/import/workbooks')->name('students.workbooks')->group(function () {
                Route::get('/',        [OfficeSheetImportController::class, 'create']);
                Route::post('/',       [OfficeSheetImportController::class, 'check'])->name('.check');
                Route::get('/check',   [OfficeSheetImportController::class, 'preview'])->name('.preview');
                Route::post('/import', [OfficeSheetImportController::class, 'store'])->name('.store');
                Route::delete('/',     [OfficeSheetImportController::class, 'destroy'])->name('.destroy');
            });
            Route::get('/students/{student}/edit',   [StudentProfileController::class, 'edit'])->name('students.edit');
            Route::put('/students/{student}',        [StudentProfileController::class, 'update'])->name('students.update');
            Route::post('/students/{student}/guardians', [StudentProfileController::class, 'addGuardian'])->name('students.guardians.store');
            Route::delete('/students/{student}/guardians/{guardian}', [StudentProfileController::class, 'removeGuardian'])->name('students.guardians.destroy');
            Route::get('/promotion',                 [PromotionController::class, 'show'])->name('promotion');
            Route::post('/promotion/{classSection}', [PromotionController::class, 'store'])->name('promotion.store');
        });

        Route::middleware('can:settings.manage')->group(function () {
            Route::put('/fee-management/online/settings', [OnlinePaymentController::class, 'updateSettings'])->name('fees.online.settings');
            Route::get('/institution',    [AdminController::class, 'institutionSettings'])->name('institution');
            Route::put('/institution',    [AdminController::class, 'updateInstitution'])->name('institution.update');
            Route::put('/institution/ai', [AdminController::class, 'updateAiLimit'])->middleware("can:feature,'ai-reports'")->name('institution.ai');
            Route::get('/campuses',          [CampusController::class, 'index'])->name('campuses');
            Route::post('/campuses',         [CampusController::class, 'store'])->name('campuses.store');
            Route::put('/campuses/{campus}', [CampusController::class, 'update'])->name('campuses.update');
        });

        Route::middleware('can:users.manage')->group(function () {
            Route::get('/users',          [AdminController::class, 'users'])->name('users');
            Route::get('/users/create',   [AdminController::class, 'createUser'])->name('users.create');
            Route::post('/users',         [AdminController::class, 'storeUser'])->name('users.store');
            Route::patch('/users/{user}/toggle', [AdminController::class, 'toggleUser'])->name('users.toggle');
            Route::post('/users/{user}/invite',  [AdminController::class, 'inviteUser'])->name('users.invite');
            Route::get('/users/{user}/edit',     [AdminController::class, 'editUser'])->name('users.edit');
            Route::put('/users/{user}',          [AdminController::class, 'updateUser'])->name('users.update');
        });

        Route::middleware('can:academics.manage')->group(function () {
            Route::get('/academic-years',         [AdminController::class, 'academicYears'])->name('academic-years');
            Route::post('/academic-years',        [AdminController::class, 'storeAcademicYear'])->name('academic-years.store');
            Route::post('/academic-years/semesters', [AdminController::class, 'storeSemester'])->name('semesters.store');
            Route::get('/grade-levels',           [AcademicSetupController::class, 'gradeLevels'])->name('grade-levels');
            Route::post('/grade-levels',          [AcademicSetupController::class, 'storeGradeLevel'])->name('grade-levels.store');
            Route::get('/departments',            [AcademicSetupController::class, 'departments'])->name('departments');
            Route::post('/departments',           [AcademicSetupController::class, 'storeDepartment'])->name('departments.store');
            Route::get('/courses',                [AcademicSetupController::class, 'courses'])->name('courses');
            Route::post('/courses',               [AcademicSetupController::class, 'storeCourse'])->name('courses.store');
            Route::get('/subjects',               [AdminController::class, 'subjects'])->name('subjects');
            Route::post('/subjects',              [AdminController::class, 'storeSubject'])->name('subjects.store');
            Route::get('/class-sections',         [AdminController::class, 'classSections'])->name('class-sections');
            Route::post('/class-sections',        [AdminController::class, 'storeClassSection'])->name('class-sections.store');
            Route::get('/class-sections/{classSection}/students',              [AcademicSetupController::class, 'sectionStudents'])->name('class-sections.students');
            Route::post('/class-sections/{classSection}/students',             [AcademicSetupController::class, 'enrollStudents'])->name('class-sections.enroll');
            Route::delete('/class-sections/{classSection}/students/{student}', [AcademicSetupController::class, 'removeStudent'])->name('class-sections.remove');
        });

        Route::middleware('can:academics.manage')->group(function () {
            Route::get('/timetable',                    [AdminTimetableController::class, 'index'])->name('timetable');
            Route::get('/timetable/periods',            [AdminTimetableController::class, 'periods'])->name('timetable.periods');
            Route::post('/timetable/periods',           [AdminTimetableController::class, 'storePeriod'])->name('timetable.periods.store');
            Route::put('/timetable/periods/{period}',   [AdminTimetableController::class, 'updatePeriod'])->name('timetable.periods.update');
            Route::delete('/timetable/periods/{period}', [AdminTimetableController::class, 'destroyPeriod'])->name('timetable.periods.destroy');
            Route::put('/timetable/days',               [AdminTimetableController::class, 'updateDays'])->name('timetable.days');
            Route::get('/timetable/teachers/{teacher}', [AdminTimetableController::class, 'teacher'])->name('timetable.teacher');
            Route::put('/timetable/{section}',          [AdminTimetableController::class, 'update'])->name('timetable.update');
        });

        Route::middleware('can:staff.manage')->group(function () {
            Route::get('/staff-attendance',          [StaffAttendanceController::class, 'index'])->name('staff-attendance');
            Route::post('/staff-attendance',         [StaffAttendanceController::class, 'save'])->name('staff-attendance.save');
            Route::get('/staff-attendance/month',    [StaffAttendanceController::class, 'month'])->name('staff-attendance.month');
            Route::put('/staff-attendance/hours',    [StaffAttendanceController::class, 'updateHours'])->name('staff-attendance.hours');
            Route::get('/staff-devices',             [StaffDeviceController::class, 'index'])->name('staff-devices');
            Route::post('/staff-devices',            [StaffDeviceController::class, 'store'])->name('staff-devices.store');
            Route::put('/staff-devices/numbers',     [StaffDeviceController::class, 'saveNumbers'])->name('staff-devices.numbers');
            Route::delete('/staff-devices/{device}', [StaffDeviceController::class, 'destroy'])->name('staff-devices.destroy');
            Route::get('/staff-leave',               [StaffLeaveController::class, 'index'])->name('staff-leave');
            Route::post('/staff-leave',              [StaffLeaveController::class, 'store'])->name('staff-leave.store');
            Route::post('/staff-leave/types',        [StaffLeaveController::class, 'storeType'])->name('staff-leave.types.store');
            Route::put('/staff-leave/types/{type}',    [StaffLeaveController::class, 'updateType'])->name('staff-leave.types.update');
            Route::delete('/staff-leave/types/{type}', [StaffLeaveController::class, 'destroyType'])->name('staff-leave.types.destroy');
            Route::post('/staff-leave/{leaveRequest}', [StaffLeaveController::class, 'decide'])->name('staff-leave.decide');
        });

        Route::middleware('can:payroll.manage')->group(function () {
            Route::get('/payroll',                   [PayrollController::class, 'index'])->name('payroll');
            Route::post('/payroll/prepare',          [PayrollController::class, 'prepare'])->name('payroll.prepare');
            Route::post('/payroll/finalise',         [PayrollController::class, 'finalise'])->name('payroll.finalise');
            Route::post('/payroll/pay',              [PayrollController::class, 'pay'])->name('payroll.pay');
            Route::get('/payroll/download',          [PayrollController::class, 'download'])->name('payroll.download');
            Route::get('/payroll/salaries',          [SalaryController::class, 'index'])->name('salaries');
            Route::put('/payroll/salaries/rules',    [SalaryController::class, 'updateRules'])->name('salaries.rules');
            Route::get('/payroll/salaries/{user}',   [SalaryController::class, 'edit'])->name('salaries.edit');
            Route::put('/payroll/salaries/{user}',   [SalaryController::class, 'update'])->name('salaries.update');
            Route::delete('/payroll/salaries/{user}', [SalaryController::class, 'destroy'])->name('salaries.destroy');
            Route::get('/payroll/{payslip}',         [PayrollController::class, 'show'])->name('payroll.show');
            Route::put('/payroll/{payslip}',         [PayrollController::class, 'update'])->name('payroll.update');
            Route::post('/payroll/{payslip}/reopen', [PayrollController::class, 'reopen'])->name('payroll.reopen');
        });

        Route::middleware('can:finance.view')->group(function () {
            Route::get('/finance',                 FinanceReportController::class)->name('finance');
            Route::get('/finance/year',            [YearSummaryController::class, 'index'])->name('finance.year');
            Route::get('/finance/year/download',   [YearSummaryController::class, 'download'])->name('finance.year.download');
        });

        Route::middleware("can:feature,'ai-reports'")->group(function () {
            Route::get('/reports',  [SchoolReportController::class, 'show'])->middleware('can:reports.view')->name('reports');
            Route::post('/reports', [SchoolReportController::class, 'write'])->middleware(['can:reports.view', 'throttle:ai'])->name('reports.write');
            Route::get('/ai-usage', AiUsageController::class)->middleware('can:settings.manage')->name('ai-usage');
        });

        Route::middleware('can:expenses.manage')->group(function () {
            Route::get('/expenses',                          [ExpenseController::class, 'index'])->name('expenses');
            Route::post('/expenses',                         [ExpenseController::class, 'store'])->name('expenses.store');
            Route::get('/expenses/download',                 [ExpenseController::class, 'download'])->name('expenses.download');
            Route::post('/expenses/categories',              [ExpenseController::class, 'storeCategory'])->name('expenses.categories.store');
            Route::put('/expenses/categories/{category}',    [ExpenseController::class, 'updateCategory'])->name('expenses.categories.update');
            Route::delete('/expenses/categories/{category}', [ExpenseController::class, 'destroyCategory'])->name('expenses.categories.destroy');
            Route::get('/expenses/{expense}',                [ExpenseController::class, 'show'])->name('expenses.show');
            Route::get('/expenses/{expense}/bill',           [ExpenseController::class, 'bill'])->name('expenses.bill');
            Route::post('/expenses/{expense}/cancel',        [ExpenseController::class, 'cancel'])->name('expenses.cancel');
        });

        Route::middleware('can:certificates.manage')->group(function () {
            Route::get('/certificates',                         [CertificateController::class, 'index'])->name('certificates');
            Route::get('/certificates/templates',               [CertificateTemplateController::class, 'index'])->name('certificates.templates');
            Route::post('/certificates/templates',              [CertificateTemplateController::class, 'store'])->name('certificates.templates.store');
            Route::put('/certificates/templates/{template}',    [CertificateTemplateController::class, 'update'])->name('certificates.templates.update');
            Route::delete('/certificates/templates/{template}', [CertificateTemplateController::class, 'destroy'])->name('certificates.templates.destroy');
            Route::get('/certificates/new/{student}/{template}',  [CertificateController::class, 'create'])->name('certificates.create')->withoutScopedBindings();
            Route::post('/certificates/new/{student}/{template}', [CertificateController::class, 'store'])->name('certificates.store')->withoutScopedBindings();
            Route::get('/certificates/{certificate}',           [CertificateController::class, 'show'])->name('certificates.show');
            Route::get('/certificates/{certificate}/print',     [CertificateController::class, 'print'])->name('certificates.print');
            Route::post('/certificates/{certificate}/cancel',   [CertificateController::class, 'cancel'])->name('certificates.cancel');
        });

        Route::middleware('can:messages.manage')->group(function () {
            Route::get('/messages',                    [MessageController::class, 'index'])->name('messages');
            Route::post('/messages',                   [MessageController::class, 'store'])->name('messages.store');
            Route::put('/messages/alerts',             [MessageController::class, 'updateAlerts'])->name('messages.alerts');
            Route::post('/messages/{delivery}/retry',  [MessageController::class, 'retry'])->name('messages.retry');
        });

        Route::middleware('can:exams.manage')->group(function () {
            Route::get('/exams',                 [AdminExamController::class, 'index'])->name('exams');
            Route::post('/exams',                [AdminExamController::class, 'store'])->name('exams.store');
            Route::put('/exams/grading-scale',   [AdminExamController::class, 'updateScale'])->name('exams.scale');
            Route::get('/exams/{exam}',          [AdminExamController::class, 'show'])->name('exams.show');
            Route::put('/exams/{exam}/papers',   [AdminExamController::class, 'updatePapers'])->name('exams.papers');
            Route::post('/exams/{exam}/publish', [AdminExamController::class, 'publish'])->name('exams.publish');
            Route::delete('/exams/{exam}',       [AdminExamController::class, 'destroy'])->name('exams.destroy');
        });

        Route::middleware('can:fees.view')->group(function () {
            Route::get('/fee-management',         [FeeController::class, 'adminIndex'])->name('fees');
            Route::get('/fee-management/class-sheet',          [ClassFeeSheetController::class, 'index'])->name('fees.sheet');
            Route::get('/fee-management/class-sheet/print',    [ClassFeeSheetController::class, 'print'])->name('fees.sheet.print');
            Route::get('/fee-management/class-sheet/download', [ClassFeeSheetController::class, 'download'])->name('fees.sheet.download');
            Route::get('/fee-management/day-book',               [DayBookController::class, 'index'])->name('fees.day-book');
            Route::get('/fee-management/day-book/download',      [DayBookController::class, 'download'])->name('fees.day-book.download');
            Route::get('/fee-management/class-summary',          [ClassSummaryController::class, 'index'])->name('fees.class-summary');
            Route::get('/fee-management/class-summary/download', [ClassSummaryController::class, 'download'])->name('fees.class-summary.download');
            Route::get('/fee-management/defaulters',          [DefaulterController::class, 'index'])->name('fees.defaulters');
            Route::get('/fee-management/defaulters/download', [DefaulterController::class, 'download'])->name('fees.defaulters.download');
            Route::get('/fee-management/online',              [OnlinePaymentController::class, 'index'])->name('fees.online');
            Route::get('/fee-management/offline',             [OfflinePaymentController::class, 'index'])->name('fees.offline');
            Route::get('/fee-management/challans/print',      [ChallanController::class, 'print'])->name('fees.challans.print');
        });

        Route::middleware('can:fees.manage')->group(function () {
            Route::get('/fee-checkout',           CheckoutController::class)->name('fee-checkout');
            Route::put('/fee-management/payments/{payment}/book-number', BookReceiptController::class)->name('fees.book-number');
            Route::get('/fee-checkout/receipts',  [FeeController::class, 'receipts'])->name('fee-checkout.receipts');
            Route::get('/fee-types',              [AdminController::class, 'feeTypes'])->name('fee-types');
            Route::post('/fee-types',             [AdminController::class, 'storeFeeType'])->name('fee-types.store');
            Route::put('/fee-types/{feeType}',    [AdminController::class, 'updateFeeType'])->name('fee-types.update');
            Route::get('/fee-management/invoice',  [FeeController::class, 'createInvoiceForm'])->name('fees.invoice.create');
            Route::post('/fee-management/invoice', [FeeController::class, 'createInvoice'])->name('fees.invoice.store');
            Route::delete('/fee-management/invoice/{invoice}',         [FeeController::class, 'destroyInvoice'])->name('fees.invoice.destroy');
            Route::delete('/fee-management/invoice/{invoice}/late-fine', [FeeController::class, 'waiveLateFine'])->name('fees.late-fine.waive');
            Route::get('/fee-management/classes',      [ChallanController::class, 'classFees'])->name('fees.classes');
            Route::put('/fee-management/classes',      [ChallanController::class, 'updateClassFees'])->name('fees.classes.update');
            Route::get('/fee-management/optional-fees', [OptionalFeeController::class, 'index'])->name('fees.optional');
            Route::put('/fee-management/optional-fees', [OptionalFeeController::class, 'update'])->name('fees.optional.update');
            Route::get('/fee-management/scholarships',                  [ScholarshipController::class, 'index'])->name('fees.scholarships');
            Route::post('/fee-management/scholarships',                 [ScholarshipController::class, 'store'])->name('fees.scholarships.store');
            Route::post('/fee-management/scholarships/give',            [ScholarshipController::class, 'give'])->name('fees.scholarships.give');
            Route::get('/fee-management/scholarships/{scholarship}',    [ScholarshipController::class, 'show'])->name('fees.scholarships.show');
            Route::put('/fee-management/scholarships/{scholarship}',    [ScholarshipController::class, 'update'])->name('fees.scholarships.update');
            Route::delete('/fee-management/scholarships/{scholarship}', [ScholarshipController::class, 'destroy'])->name('fees.scholarships.destroy');
            Route::delete('/fee-management/scholarships/{scholarship}/students/{student}', [ScholarshipController::class, 'remove'])->name('fees.scholarships.remove');
            Route::get('/fee-management/challans',     [ChallanController::class, 'index'])->name('fees.challans');
            Route::post('/fee-management/challans',    [ChallanController::class, 'store'])->name('fees.challans.store');
            Route::put('/fee-management/challans/automatic', [ChallanController::class, 'updateAutomatic'])->name('fees.challans.automatic');
            Route::delete('/fee-management/challans',  [ChallanController::class, 'destroy'])->name('fees.challans.destroy');
            Route::get('/fee-management/settings',     [ChallanController::class, 'settings'])->name('fees.settings');
            Route::post('/fee-management/offline/{offlinePayment}/apply',  [OfflinePaymentController::class, 'apply'])->name('fees.offline.apply');
            Route::post('/fee-management/offline/{offlinePayment}/handle', [OfflinePaymentController::class, 'handle'])->name('fees.offline.handle');
            Route::delete('/fee-management/offline/counters/{counter}',    [OfflinePaymentController::class, 'stop'])->name('fees.offline.stop');
            Route::post('/fee-management/online/{onlinePayment}', [OnlinePaymentController::class, 'handle'])->name('fees.online.handle');
            Route::put('/fee-management/settings',     [ChallanController::class, 'updateSettings'])->name('fees.settings.update');
            Route::post('/fee-management/late-fines',  [ChallanController::class, 'applyLateFines'])->name('fees.late-fines.apply');
            Route::put('/fee-management/students/{student}', [ChallanController::class, 'updateArrangement'])->name('fees.arrangement');
            Route::post('/fee-management/invoice/{invoice}/payments', [FeeController::class, 'recordPayment'])->name('fees.payment.store');
            Route::post('/fee-management/students/{student}/payments', [FeeController::class, 'recordGroupPayment'])->name('fees.group-payment.store');
        });

        // Only an admin decides what other people may do.
        Route::middleware('role:admin')->group(function () {
            Route::get('/roles',             [RoleController::class, 'index'])->name('roles');
            Route::post('/roles',            [RoleController::class, 'store'])->name('roles.store');
            Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
            Route::put('/roles/{role}',      [RoleController::class, 'update'])->name('roles.update');
            Route::delete('/roles/{role}',   [RoleController::class, 'destroy'])->name('roles.destroy');
        });
    });
});
