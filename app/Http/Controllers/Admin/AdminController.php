<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Department;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\ParentGuardian;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    // ── Institution Settings ───────────────────────────────────────────────────

    public function institutionSettings()
    {
        $institution = Auth::user()->institution;
        return view('admin.institution', compact('institution'));
    }

    public function updateInstitution(Request $request)
    {
        $institution = Auth::user()->institution;

        $data = $request->validate([
            'name'     => 'required|string|max:255',
            'phone'    => 'nullable|string|max:20',
            'email'    => 'nullable|email|max:255',
            'address'  => 'nullable|string|max:500',
            'website'  => 'nullable|url|max:255',
            'timezone' => 'nullable|string|max:50',
            'currency' => 'nullable|string|size:3',
            'logo'     => 'nullable|image|max:2048',
        ]);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $institution->update($data);
        return back()->with('success', 'Institution settings updated.');
    }

    // ── User Management ────────────────────────────────────────────────────────

    public function users(Request $request)
    {
        $institution  = Auth::user()->institution;
        $query = User::where('institution_id', $institution->id)->with('role');

        if ($role = $request->query('role')) {
            $query->whereHas('role', fn($q) => $q->where('slug', $role));
        }
        if ($search = $request->query('search')) {
            $query->where(fn($q) => $q->where('name','like',"%{$search}%")->orWhere('email','like',"%{$search}%"));
        }

        $users = $query->latest()->paginate(25);
        $roles = Role::all();

        return view('admin.users', compact('users', 'roles'));
    }

    public function createUser(Request $request)
    {
        $roles       = Role::all();
        $departments = Department::where('institution_id', Auth::user()->institution_id)->get();
        $gradeLevels = GradeLevel::where('institution_id', Auth::user()->institution_id)->get();
        return view('admin.user-form', compact('roles','departments','gradeLevels'));
    }

    public function storeUser(Request $request)
    {
        $institution = Auth::user()->institution;

        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'email'         => 'required|email|unique:users,email',
            'role_id'       => 'required|exists:roles,id',
            'phone'         => 'nullable|string|max:20',
            'gender'        => 'nullable|in:male,female,other',
            'date_of_birth' => 'nullable|date',
            // Teacher specific
            'department_id'     => 'nullable|exists:departments,id',
            'employee_id'       => 'nullable|string|max:50',
            'qualification'     => 'nullable|string|max:255',
            'employment_type'   => 'nullable|in:full_time,part_time,contract',
            // Student specific
            'grade_level_id'    => 'nullable|exists:grade_levels,id',
            // Parent specific
            'relation'          => 'nullable|string|max:50',
            'student_ids'       => 'nullable|array',
            'student_ids.*'     => 'exists:students,id',
        ]);

        DB::transaction(function () use ($data, $institution) {
            $role = Role::find($data['role_id']);

            $user = User::create([
                'name'           => $data['name'],
                'email'          => $data['email'],
                'phone'          => $data['phone'] ?? null,
                'gender'         => $data['gender'] ?? null,
                'date_of_birth'  => $data['date_of_birth'] ?? null,
                'password'       => Hash::make(str()->random(12)),
                'institution_id' => $institution->id,
                'role_id'        => $role->id,
                'is_active'      => true,
            ]);

            if ($role->slug === 'teacher') {
                Teacher::create([
                    'user_id'           => $user->id,
                    'institution_id'    => $institution->id,
                    'department_id'     => $data['department_id'] ?? null,
                    'employee_id'       => $data['employee_id'] ?? 'EMP-' . str_pad($user->id, 5, '0', STR_PAD_LEFT),
                    'qualification'     => $data['qualification'] ?? null,
                    'employment_type'   => $data['employment_type'] ?? 'full_time',
                ]);
            } elseif ($role->slug === 'student') {
                Student::create([
                    'user_id'        => $user->id,
                    'institution_id' => $institution->id,
                    'grade_level_id' => $data['grade_level_id'] ?? null,
                    'student_id'     => 'STU-' . str_pad($user->id, 6, '0', STR_PAD_LEFT),
                    'admission_date' => today(),
                ]);
            } elseif ($role->slug === 'parent') {
                $guardian = ParentGuardian::create([
                    'user_id'  => $user->id,
                    'relation' => $data['relation'] ?? null,
                ]);
                if (!empty($data['student_ids'])) {
                    $primary = true;
                    foreach ($data['student_ids'] as $sid) {
                        $guardian->students()->attach($sid, ['is_primary' => $primary]);
                        $primary = false;
                    }
                }
            }
        });

        return redirect()->route('admin.users')->with('success', 'User created successfully.');
    }

    public function toggleUser(User $user)
    {
        abort_unless($user->institution_id === Auth::user()->institution_id, 403);
        $user->update(['is_active' => !$user->is_active]);
        return back()->with('success', $user->is_active ? 'User activated.' : 'User deactivated.');
    }

    // ── Academic Year / Semester ───────────────────────────────────────────────

    public function academicYears()
    {
        $academicYears = AcademicYear::where('institution_id', Auth::user()->institution_id)
            ->with('semesters')
            ->orderByDesc('start_date')
            ->get();
        return view('admin.academic-years', compact('academicYears'));
    }

    public function storeAcademicYear(Request $request)
    {
        $data = $request->validate([
            'name'       => 'required|string|max:100',
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after:start_date',
            'is_current' => 'boolean',
        ]);

        if (!empty($data['is_current'])) {
            AcademicYear::where('institution_id', Auth::user()->institution_id)->update(['is_current' => false]);
        }

        AcademicYear::create(array_merge($data, ['institution_id' => Auth::user()->institution_id]));
        return back()->with('success', 'Academic year created.');
    }

    public function storeSemester(Request $request)
    {
        $data = $request->validate([
            'name'       => 'required|string|max:100',
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after:start_date',
            'is_current' => 'boolean',
            'academic_year_id' => 'required'
        ]);

        if (!empty($data['is_current'])) {
            Semester::whereHas('academicYear', fn($q) => $q->where('institution_id', Auth::user()->institution_id))
                ->update(['is_current' => false]);
        }

        Semester::create($data);
        return back()->with('success', 'Semester created.');
    }

    // ── Subjects / Courses ─────────────────────────────────────────────────────

    public function subjects()
    {
        $subjects    = Subject::where('institution_id', Auth::user()->institution_id)->with('department')->get();
        $departments = Department::where('institution_id', Auth::user()->institution_id)->get();
        return view('admin.subjects', compact('subjects', 'departments'));
    }

    public function storeSubject(Request $request)
    {
        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'code'          => 'nullable|string|max:20',
            'department_id' => 'nullable|exists:departments,id',
            'credit_hours'  => 'required|integer|min:1',
            'description'   => 'nullable|string',
            'icon'          => 'nullable|string|max:50',
        ]);
        Subject::create(array_merge($data, ['institution_id' => Auth::user()->institution_id]));
        return back()->with('success', 'Subject created.');
    }

    public function classSections()
    {
        $classSections    = ClassSection::where('institution_id', Auth::user()->institution_id)
            ->with(['gradeLevel','academicYear','classTeacher.user'])
            ->get();
        $gradeLevels = GradeLevel::where('institution_id', Auth::user()->institution_id)->get();
        $academicYears       = AcademicYear::where('institution_id', Auth::user()->institution_id)->get();
        $teachers    = Teacher::where('institution_id', Auth::user()->institution_id)->with('user')->get();
        return view('admin.class-sections', compact('classSections','gradeLevels','academicYears','teachers'));
    }

    public function storeClassSection(Request $request)
    {
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'grade_level_id'   => 'required|exists:grade_levels,id',
            'academic_year_id' => 'required|exists:academic_years,id',
            'capacity'         => 'required|integer|min:1',
            'class_teacher_id' => 'nullable|exists:teachers,id',
        ]);
        ClassSection::create(array_merge($data, ['institution_id' => Auth::user()->institution_id]));
        return back()->with('success', 'Class section created.');
    }

    // ── Fee Types ──────────────────────────────────────────────────────────────

    public function feeTypes()
    {
        $feeTypes = FeeType::where('institution_id', Auth::user()->institution_id)->get();
        return view('admin.fee-types', compact('feeTypes'));
    }

    public function storeFeeType(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:100',
            'description'    => 'nullable|string',
            'default_amount' => 'required|numeric|min:0',
            'frequency'      => 'required|in:once,monthly,quarterly,annually,semester',
            'is_mandatory'   => 'boolean',
        ]);

        FeeType::create(array_merge($data, ['institution_id' => Auth::user()->institution_id]));
        return back()->with('success', 'Fee type created.');
    }
}
