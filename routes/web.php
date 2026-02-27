<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentRecordController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// ── Public ─────────────────────────────────────────────────────────────────────

Route::get('/', fn() => redirect()->route('login'))->name('home');

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login',    [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login',   [AuthController::class, 'login'])->name('login.post');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password',[AuthController::class, 'sendResetLink'])->name('password.email');
});

// Public admission portal
Route::get('/apply',                              [AdmissionController::class, 'create'])->name('admissions.apply');
Route::post('/apply/step1',                       [AdmissionController::class, 'storeStep1'])->name('admissions.step1');
Route::get('/apply/{admission}/step2',            [AdmissionController::class, 'step2'])->name('admissions.step2');
Route::post('/apply/{admission}/step2',           [AdmissionController::class, 'storeStep2'])->name('admissions.step2.post');
Route::get('/apply/{admission}/step3',            [AdmissionController::class, 'step3'])->name('admissions.step3');
Route::post('/apply/{admission}/step3',           [AdmissionController::class, 'storeStep3'])->name('admissions.step3.post');
Route::get('/apply/{admission}/submitted',        [AdmissionController::class, 'submitted'])->name('admissions.submitted');

// ── Authenticated ───────────────────────────────────────────────────────────────

Route::middleware(['auth'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard (role-based)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profile
    Route::get('/profile',           [AuthController::class, 'showProfile'])->name('profile');
    Route::put('/profile',           [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password',  [AuthController::class, 'changePassword'])->name('profile.password');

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

    Route::middleware('role:admin,teacher')->group(function () {
        Route::get('/announcements/create',             [CommunicationController::class, 'createAnnouncement'])->name('announcements.create');
        Route::post('/announcements',                   [CommunicationController::class, 'storeAnnouncement'])->name('announcements.store');
        Route::get('/announcements/{announcement}/edit',[CommunicationController::class, 'editAnnouncement'])->name('announcements.edit');
        Route::put('/announcements/{announcement}',     [CommunicationController::class, 'updateAnnouncement'])->name('announcements.update');
        Route::delete('/announcements/{announcement}',  [CommunicationController::class, 'deleteAnnouncement'])->name('announcements.delete');
        Route::post('/events',                          [CommunicationController::class, 'storeEvent'])->name('events.store');
    });

    // ── Student Module ────────────────────────────────────────────────────────

    Route::middleware('role:student')->prefix('student')->name('student.')->group(function () {
        Route::get('/progress',                    [StudentController::class, 'academicProgress'])->name('progress');
        Route::get('/assignments',                 [StudentController::class, 'assignments'])->name('assignments');
        Route::post('/assignments/{assignment}/submit', [StudentController::class, 'submitAssignment'])->name('assignments.submit');
        Route::get('/attendance',                  [StudentController::class, 'attendance'])->name('attendance');
        Route::get('/grades',                      [StudentController::class, 'grades'])->name('grades');
    });

    // ── Teacher Module ────────────────────────────────────────────────────────

    Route::middleware('role:teacher')->prefix('teacher')->name('teacher.')->group(function () {
        Route::get('/courses',                              [TeacherController::class, 'courses'])->name('courses');
        Route::get('/courses/{course}/students',            [TeacherController::class, 'courseStudents'])->name('course.students');
        Route::get('/courses/{course}/attendance',          [TeacherController::class, 'attendanceForm'])->name('attendance');
        Route::post('/courses/{course}/attendance',         [TeacherController::class, 'saveAttendance'])->name('attendance.save');
        Route::get('/courses/{course}/grades',              [TeacherController::class, 'gradesForm'])->name('grades');
        Route::post('/courses/{course}/grades',             [TeacherController::class, 'saveGrades'])->name('grades.save');
        Route::get('/courses/{course}/assignments',         [TeacherController::class, 'assignments'])->name('assignments');
        Route::get('/courses/{course}/assignments/create',  [TeacherController::class, 'createAssignment'])->name('assignments.create');
        Route::post('/courses/{course}/assignments',        [TeacherController::class, 'storeAssignment'])->name('assignments.store');
        Route::get('/courses/{course}/assignments/{assignment}/edit',   [TeacherController::class, 'editAssignment'])->name('assignments.edit');
        Route::put('/courses/{course}/assignments/{assignment}',        [TeacherController::class, 'updateAssignment'])->name('assignments.update');
        Route::delete('/courses/{course}/assignments/{assignment}',     [TeacherController::class, 'deleteAssignment'])->name('assignments.delete');
        Route::get('/courses/{course}/assignments/{assignment}/submissions', [TeacherController::class, 'submissions'])->name('submissions');
        Route::post('/courses/{course}/assignments/{assignment}/submissions/{submission}/grade', [TeacherController::class, 'gradeSubmission'])->name('submissions.grade');
    });

    // ── Fee Management ────────────────────────────────────────────────────────

    Route::prefix('fees')->name('fees.')->group(function () {
        Route::get('/',                     [FeeController::class, 'index'])->name('index');
        Route::get('/{student}',            [FeeController::class, 'index'])->name('student');
        Route::get('/invoice/{invoice}',    [FeeController::class, 'showInvoice'])->name('invoice');
        Route::post('/invoice/{invoice}/pay',[FeeController::class, 'pay'])->name('pay');
        Route::post('/payment-methods',     [FeeController::class, 'addPaymentMethod'])->name('payment-method.store');
        Route::delete('/payment-methods/{method}', [FeeController::class, 'deletePaymentMethod'])->name('payment-method.delete');
    });

    // ── Student Digital Master Record ─────────────────────────────────────────

    Route::prefix('records')->name('records.')->group(function () {
        Route::get('/{student}',                              [StudentRecordController::class, 'show'])->name('show');
        Route::get('/{student}/print',                        [StudentRecordController::class, 'print'])->name('print');
        Route::post('/{student}/extracurricular',             [StudentRecordController::class, 'addExtracurricular'])->name('extracurricular.store');
    });

    Route::middleware('role:admin,teacher')->prefix('records')->name('records.admin.')->group(function () {
        Route::post('/{student}/disciplinary',                [StudentRecordController::class, 'addDisciplinary'])->name('disciplinary.store');
        Route::put('/{student}/year/{year}',                  [StudentRecordController::class, 'updateRecord'])->name('update');
    });

    // ── Admin Module ──────────────────────────────────────────────────────────

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/admissions',                    [AdmissionController::class, 'index'])->name('admissions');
        Route::get('/admissions/{admission}',        [AdmissionController::class, 'show'])->name('admissions.show');
        Route::patch('/admissions/{admission}/status',[AdmissionController::class, 'updateStatus'])->name('admissions.status');

        Route::get('/institution',    [AdminController::class, 'institutionSettings'])->name('institution');
        Route::put('/institution',    [AdminController::class, 'updateInstitution'])->name('institution.update');

        Route::get('/users',          [AdminController::class, 'users'])->name('users');
        Route::get('/users/create',   [AdminController::class, 'createUser'])->name('users.create');
        Route::post('/users',         [AdminController::class, 'storeUser'])->name('users.store');
        Route::patch('/users/{user}/toggle', [AdminController::class, 'toggleUser'])->name('users.toggle');

        Route::get('/academic-years',         [AdminController::class, 'academicYears'])->name('academic-years');
        Route::post('/academic-years',        [AdminController::class, 'storeAcademicYear'])->name('academic-years.store');
        Route::post('/academic-years/semesters', [AdminController::class, 'storeSemester'])->name('semesters.store');

        Route::get('/subjects',               [AdminController::class, 'subjects'])->name('subjects');
        Route::post('/subjects',              [AdminController::class, 'storeSubject'])->name('subjects.store');
        Route::get('/class-sections',         [AdminController::class, 'classSections'])->name('class-sections');
        Route::post('/class-sections',        [AdminController::class, 'storeClassSection'])->name('class-sections.store');

        Route::get('/fee-types',              [AdminController::class, 'feeTypes'])->name('fee-types');
        Route::post('/fee-types',             [AdminController::class, 'storeFeeType'])->name('fee-types.store');
        Route::get('/fee-management',         [FeeController::class, 'adminIndex'])->name('fees');
        Route::post('/fee-management/invoice',[FeeController::class, 'createInvoice'])->name('fees.invoice.create');
    });
});
