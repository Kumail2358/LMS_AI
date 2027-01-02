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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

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
            'code'     => ['required', 'string', 'max:50', Rule::unique('institutions', 'code')->ignore($institution->id)],
            'website'  => 'nullable|url|max:255',
            'timezone' => 'required|timezone',
            'currency' => 'required|string|size:3|uppercase',
            'logo'     => 'nullable|image|max:2048',
        ]);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $institution->update($data);
        return back()->with('success', 'Institution settings updated.');
    }

    public function updateAiLimit(Request $request)
    {
        $institution = Auth::user()->institution;
        $max         = $institution->aiMaxRupeesPerStudent();

        $institution->update($request->validate(
            ['ai_rupees_per_student' => ['required', 'numeric', 'decimal:0,2', 'min:0', "max:{$max}"]],
            ['ai_rupees_per_student.max' => "The limit can be up to Rs. {$max}."],
            ['ai_rupees_per_student' => 'limit'],
        ));

        return back()->with('success', $institution->aiLimit() > 0 ? 'AI limit saved.' : 'AI is now off for your school.');
    }

    // ── User Management ────────────────────────────────────────────────────────

    public function users(Request $request)
    {
        $query = User::forStaff(Auth::user())->with('role', 'student.campus', 'campus');

        if ($role = $request->query('role')) {
            $query->whereHas('role', fn($q) => $q->where('slug', $role));
        }
        if ($search = $request->query('search')) {
            $query->where(fn($q) => $q->where('name','like',"%{$search}%")->orWhere('email','like',"%{$search}%"));
        }

        $users = $query->latest()->paginate(25);
        $roles = Role::forInstitution(Auth::user()->institution_id)->orderBy('id')->get();

        return view('admin.users', compact('users', 'roles'));
    }

    public function createUser(Request $request)
    {
        $roles       = $this->assignableRoles();
        $campuses    = $this->campuses();
        $departments = Department::where('institution_id', Auth::user()->institution_id)->get();
        $gradeLevels = GradeLevel::where('institution_id', Auth::user()->institution_id)->orderBy('order')->get();
        $students    = Student::forStaff(Auth::user())->with('user', 'gradeLevel')->get()->sortBy('user.name');
        return view('admin.user-form', compact('roles','campuses','departments','gradeLevels','students'));
    }

    public function storeUser(Request $request)
    {
        $institution = Auth::user()->institution;

        $data = $request->validate([
            'name'          => 'required|string|max:255',
            'email'         => [$this->needsEmail(Role::find($request->integer('role_id'))) ? 'required' : 'nullable', 'email', 'unique:users,email'],
            'role_id'       => ['required', Rule::in($this->assignableRoles()->modelKeys())],
            'campus_id'     => $this->campusRule(),
            'phone'         => 'nullable|string|max:20',
            'password'      => ['nullable', 'confirmed', Password::defaults()],
            'is_active'     => 'boolean',
            'gender'        => 'nullable|in:male,female,other',
            'date_of_birth' => 'nullable|date',
            // Teacher specific
            'department_id'     => ['nullable', $this->existsInInstitution('departments')],
            'employee_id'       => 'nullable|string|max:50|unique:teachers,employee_id',
            'qualification'     => 'nullable|string|max:255',
            'employment_type'   => 'nullable|in:full_time,part_time,contract',
            // Student specific
            'grade_level_id'    => ['nullable', $this->existsInInstitution('grade_levels')],
            // Parent specific
            'relation'          => 'nullable|string|max:50',
            'student_ids'       => 'nullable|array',
            'student_ids.*'     => [$this->existsInScope('students')],
        ]);

        $user = DB::transaction(function () use ($data, $institution, $request) {
            $role     = Role::find($data['role_id']);
            $campusId = $this->campusFor($role, $data['campus_id'] ?? null);

            $user = User::create([
                'name'           => $data['name'],
                'email'          => $data['email'] ?? null,
                'phone'          => $data['phone'] ?? null,
                'gender'         => $data['gender'] ?? null,
                'date_of_birth'  => $data['date_of_birth'] ?? null,
                'password'       => Hash::make($data['password'] ?? str()->random(40)),
                'institution_id' => $institution->id,
                'role_id'        => $role->id,
                'campus_id'      => $role->slug === 'student' ? null : $campusId,
                'is_active'      => $request->boolean('is_active'),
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
                    'campus_id'      => $campusId,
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

            return $user;
        });

        if (!empty($data['password'])) {
            return redirect()->route('admin.users')->with('success', "{$user->name} can now sign in with the password you set.");
        }

        if (!$user->email) {
            return redirect()->route('admin.users')->with('success', "{$user->name} was added. They cannot sign in without an email address.");
        }

        return redirect()->route('admin.users')->with($this->invitationResult($user));
    }

    public function editUser(User $user)
    {
        $this->ensureCanManage($user);

        $roles    = $this->officeRolesFor($user);
        $campuses = $this->campuses();

        return view('admin.user-edit', compact('user', 'roles', 'campuses'));
    }

    public function updateUser(Request $request, User $user)
    {
        $this->ensureCanManage($user);

        $data = $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => [$user->isStaff() && $this->needsEmail(Role::find($request->integer('role_id')) ?? $user->role) ? 'required' : 'nullable', 'email', Rule::unique('users')->ignore($user)],
            'phone'     => 'nullable|string|max:20',
            'role_id'   => $user->isOfficeStaff() ? ['required', Rule::in($this->officeRolesFor($user)->modelKeys())] : 'prohibited',
            'campus_id' => $user->isParent() ? 'prohibited' : $this->campusRule(),
        ]);

        DB::transaction(function () use ($data, $user) {
            $role     = isset($data['role_id']) ? Role::find($data['role_id']) : $user->role;
            $campusId = $this->campusFor($role, $data['campus_id'] ?? null);

            $user->fill(collect($data)->only(['name', 'email', 'phone'])->all());

            if ($user->isStaff()) {
                $user->fill(['role_id' => $role->id, 'campus_id' => $campusId]);
            } elseif ($campusId && $user->student && $user->student->campus_id !== $campusId) {
                // Their class section belongs to the old campus.
                $user->student->enrollments()->where('status', 'active')->update(['status' => 'dropped']);
                $user->student->update(['campus_id' => $campusId]);
            }

            $user->save();
        });

        return redirect()->route('admin.users')->with('success', "{$user->name} updated.");
    }

    public function toggleUser(User $user)
    {
        abort_if($user->is(Auth::user()), 422, 'You cannot deactivate your own account.');
        $this->ensureCanManage($user);
        $user->update(['is_active' => !$user->is_active]);
        return back()->with('success', $user->is_active ? 'User activated.' : 'User deactivated.');
    }

    public function inviteUser(User $user)
    {
        $this->ensureCanManage($user);

        if (!$user->email) {
            return back()->with('error', "{$user->name} has no email address. Add one first.");
        }

        return back()->with($this->invitationResult($user));
    }

    /**
     * Only accounts in the manager's school and campus, and with no more power than their own.
     * Nobody edits their own role here: Profile covers the rest.
     */
    private function ensureCanManage(User $user): void
    {
        abort_unless(User::forStaff(Auth::user())->whereKey($user->id)->exists(), 403);
        abort_unless($user->is(Auth::user()) ? $user->isAdmin() : Auth::user()->canAssign($user->role), 403);
    }

    private function assignableRoles(): Collection
    {
        return Role::forInstitution(Auth::user()->institution_id)->orderBy('id')->get()
            ->filter(fn (Role $role) => Auth::user()->canAssign($role))
            ->values();
    }

    /**
     * Roles an office account can switch to. Teachers, students and parents keep theirs, because
     * they have a profile tied to it. Nobody changes their own, so a school keeps its admin.
     */
    private function officeRolesFor(User $user): Collection
    {
        return match (true) {
            $user->is(Auth::user())  => Role::whereKey($user->role_id)->get(),
            $user->isOfficeStaff()   => $this->assignableRoles()->filter(fn (Role $role) => $role->isOffice() || $role->slug === 'admin')->values(),
            default                  => new Collection(),
        };
    }

    private function campusRule(): array
    {
        return ['nullable', Rule::in($this->campuses()->modelKeys())];
    }

    /** An admin always covers the whole school, and staff of one campus only add people to it. */
    private function campusFor(Role $role, ?int $chosen): ?int
    {
        return $role->slug === 'admin' ? null : (Auth::user()->campus_id ?? $chosen);
    }

    /** New accounts need an email to sign in with, except support staff, whose role can do nothing in the app. */
    private function needsEmail(?Role $role): bool
    {
        return !$role?->isOffice() || $role->grantedPermissions() !== [];
    }

    private function invitationResult(User $user): array
    {
        return $user->sendInvitation()
            ? ['success' => "Invitation sent to {$user->email}."]
            : ['error' => "The account for {$user->name} exists, but the invitation email could not be sent. Check the mail settings, then use Send invitation on the Users page."];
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
            'term'       => 'required|in:first,second,third,summer',
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after:start_date',
            'is_current' => 'boolean',
            'academic_year_id' => ['required', $this->existsInInstitution('academic_years')],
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
            'department_id' => ['nullable', $this->existsInInstitution('departments')],
            'credit_hours'  => 'required|integer|min:1',
            'description'   => 'nullable|string',
            'icon'          => 'nullable|string|max:50',
        ]);
        Subject::create(array_merge($data, ['institution_id' => Auth::user()->institution_id]));
        return back()->with('success', 'Subject created.');
    }

    public function classSections()
    {
        $classSections    = ClassSection::forStaff(Auth::user())
            ->with(['campus','gradeLevel','academicYear','classTeacher.user'])
            ->get();
        $gradeLevels = GradeLevel::where('institution_id', Auth::user()->institution_id)->get();
        $academicYears       = AcademicYear::where('institution_id', Auth::user()->institution_id)->get();
        $teachers    = Teacher::where('institution_id', Auth::user()->institution_id)->workingAt(Auth::user()->campus_id)->with('user')->get();
        $campuses    = $this->campuses();
        return view('admin.class-sections', compact('classSections','gradeLevels','academicYears','teachers','campuses'));
    }

    public function storeClassSection(Request $request)
    {
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'campus_id'        => ['required', Rule::in($this->campuses()->modelKeys())],
            'grade_level_id'   => ['required', $this->existsInInstitution('grade_levels')],
            'academic_year_id' => ['required', $this->existsInInstitution('academic_years')],
            'capacity'         => 'required|integer|min:1',
            'class_teacher_id' => ['nullable', $this->existsInInstitution('teachers')],
        ]);
        $this->ensureTeacherWorksAt($data['class_teacher_id'] ?? null, $data['campus_id'], 'class_teacher_id');
        ClassSection::create(array_merge($data, ['institution_id' => Auth::user()->institution_id]));
        return back()->with('success', 'Class section created.');
    }

    // ── Fee Types ──────────────────────────────────────────────────────────────

    public function feeTypes()
    {
        $feeTypes = FeeType::where('institution_id', Auth::user()->institution_id)->orderBy('id')->get();
        $names    = $feeTypes->pluck('name')->map(fn (string $name) => strtolower($name));
        // The usual parts of a monthly fee that the school does not have yet, to add with one click.
        $usual    = array_filter(FeeType::USUAL, fn (array $fee) => !$names->contains(strtolower($fee['name']))
            && !($fee['is_tuition'] && $feeTypes->contains('is_tuition', true)));

        return view('admin.fee-types', compact('feeTypes', 'usual'));
    }

    public function storeFeeType(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:100',
            'description'    => 'nullable|string',
            'default_amount' => 'required|numeric|min:0',
            'frequency'      => 'required|in:once,monthly,quarterly,annually,semester',
            'is_mandatory'   => 'boolean',
            'is_tuition'     => 'boolean',
        ]);

        // An unticked box is not sent, so read it explicitly.
        $data['is_mandatory'] = $request->boolean('is_mandatory');
        $data['is_tuition']   = $request->boolean('is_tuition');

        FeeType::create(array_merge($data, ['institution_id' => Auth::user()->institution_id]));
        return back()->with('success', 'Fee type created.');
    }

    /** Monthly fees are the ones that go on the automatic challans. */
    public function updateFeeType(Request $request, FeeType $feeType)
    {
        $this->ensureSameInstitution($feeType->institution_id);

        $feeType->fill($request->validate([
            'frequency'    => 'required|in:once,monthly,quarterly,annually,semester',
            'is_mandatory' => 'sometimes|required|boolean',
        ]) + ['is_tuition' => $request->boolean('is_tuition')]);
        $turned = $feeType->isDirty('is_mandatory');

        DB::transaction(function () use ($feeType, $turned) {
            $feeType->save();
            // Everyone paid it until now, so they all keep it until the office turns it off for them.
            if ($turned && !$feeType->is_mandatory) {
                $feeType->students()->syncWithoutDetaching(Student::where('institution_id', $feeType->institution_id)->where('status', 'active')->pluck('id'));
            }
        });

        return back()->with('success', "{$feeType->name} saved." . (!$turned ? '' : ($feeType->is_mandatory
            ? ' Every student of a class with an amount for it will pay it on new challans.'
            : ' It is optional now. Every student still has it, so turn it off for those who do not need it on the Optional Fees page.')));
    }
}
