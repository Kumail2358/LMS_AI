<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\ParentGuardian;
use App\Models\Student;
use App\Models\User;
use App\Services\FamilyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentProfileController extends Controller
{
    public const STATUSES = ['active' => 'Active', 'suspended' => 'Suspended', 'withdrawn' => 'Withdrawn', 'alumni' => 'Alumni'];

    public function index(Request $request)
    {
        $students = Student::forStaff(Auth::user())
            ->with(['user', 'gradeLevel', 'campus', 'guardians.user'])
            // What each student owes, for staff who may see fees.
            ->when(Auth::user()->can('fees.view'), fn ($q) => $q->with(['invoices' => fn ($q) => $q->unpaid()->withPaid()]))
            ->where('status', $request->query('status') ?: 'active')
            ->when($request->query('grade_level_id'), fn ($q, $id) => $q->where('grade_level_id', $id))
            ->when($request->query('campus_id'), fn ($q, $id) => $q->where('campus_id', $id))
            ->when($request->query('search'), fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('student_id', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('guardians.user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))))
            ->tap(fn ($q) => $this->sort($q, (string) $request->query('sort'), $request->query('direction') === 'desc' ? 'desc' : 'asc'))
            ->latest('id')
            ->paginate(25);

        return view('admin.students', [
            'students'    => $students,
            'gradeLevels' => $this->gradeLevels(),
            'campuses'    => $this->campuses(),
        ]);
    }

    /** Sorted in the database, so the order runs across every page of the list. */
    private function sort(Builder $students, string $column, string $direction): void
    {
        $by = match ($column) {
            'name'   => User::select('name')->whereColumn('users.id', 'students.user_id'),
            'grade'  => GradeLevel::select('order')->whereColumn('grade_levels.id', 'students.grade_level_id'),
            'parent' => User::select('users.name')
                ->join('parents_guardians', 'parents_guardians.user_id', '=', 'users.id')
                ->join('guardian_student', 'guardian_student.guardian_id', '=', 'parents_guardians.id')
                ->whereColumn('guardian_student.student_id', 'students.id')
                ->orderByDesc('guardian_student.is_primary')->orderBy('parents_guardians.id')->limit(1),
            // Only for staff who may see fees: the order alone would tell who owes the most.
            'dues'   => Auth::user()->can('fees.view') ? Invoice::unpaid()->whereColumn('invoices.student_id', 'students.id')
                ->selectRaw("coalesce(sum(net_amount - coalesce((select sum(payments.amount) from payments where payments.invoice_id = invoices.id and payments.status = 'success'), 0)), 0)") : null,
            default  => null,
        };

        if ($by) {
            $students->orderBy($by, $direction);
        }
    }

    public function edit(Student $student)
    {
        $this->ensureInScope($student);

        return view('admin.student-edit', [
            'student'     => $student->load(['user', 'guardians.user']),
            'siblings'    => $student->siblings()->with(['user', 'gradeLevel'])->get(),
            'gradeLevels' => $this->gradeLevels(),
        ]);
    }

    public function update(Request $request, Student $student)
    {
        $this->ensureInScope($student);

        $account = $request->validate([
            'name'          => 'required|string|max:255',
            'email'         => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($student->user_id)],
            'phone'         => 'nullable|string|max:20',
            'gender'        => 'nullable|in:male,female,other',
            'date_of_birth' => 'nullable|date|before:today',
            'nationality'   => 'nullable|string|max:100',
            'address'       => 'nullable|string|max:255',
        ]);
        $profile = $request->validate([
            'student_id'     => ['required', 'string', 'max:50', Rule::unique('students')->ignore($student)],
            'grade_level_id' => ['nullable', $this->existsInInstitution('grade_levels')],
            'status'         => ['required', Rule::in(array_keys(self::STATUSES))],
            'admission_date' => 'nullable|date',
            'b_form_number'  => 'nullable|string|max:20',
            'blood_group'    => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'medical_notes'  => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($student, $account, $profile) {
            $student->user->update($account);
            $student->update($profile);

            // Leaving the school frees their place in class. A suspended student keeps it.
            if (in_array($student->status, ['withdrawn', 'alumni'], true)) {
                $student->enrollments()->where('status', 'active')->update(['status' => $student->status === 'alumni' ? 'completed' : 'dropped']);
            }
        });

        return redirect()->route('admin.students.edit', $student)->with('success', "{$student->name} updated.");
    }

    public function addGuardian(Request $request, Student $student, FamilyService $families)
    {
        $this->ensureInScope($student);

        $data = $request->validate([
            'guardian_name'     => 'required|string|max:255',
            'guardian_relation' => 'required|in:father,mother,guardian',
            'guardian_phone'    => 'required_without:guardian_email|nullable|string|max:20',
            'guardian_email'    => 'nullable|email|max:255',
        ]);

        if ($families->emailClashes($student->institution_id, $data['guardian_email'] ?? null)) {
            return back()->withInput()->withErrors(['guardian_email' => 'This email belongs to an account that is not a parent at this school.']);
        }

        $guardian = DB::transaction(fn () => $families->linkGuardian($student, [
            'name'     => $data['guardian_name'],
            'relation' => $data['guardian_relation'],
            'phone'    => $data['guardian_phone'] ?? null,
            'email'    => $data['guardian_email'] ?? null,
        ]));

        return back()->with('success', $guardian->wasRecentlyCreated
            ? "{$guardian->name} added."
            : "{$guardian->name} already has a record at this school, so it was linked to {$student->name}.");
    }

    public function removeGuardian(Student $student, ParentGuardian $guardian)
    {
        $this->ensureInScope($student);
        $student->guardians()->detach($guardian->id);

        return back()->with('success', "{$guardian->name} can no longer see {$student->name}.");
    }

    private function gradeLevels()
    {
        return GradeLevel::where('institution_id', Auth::user()->institution_id)->orderBy('order')->get();
    }
}
