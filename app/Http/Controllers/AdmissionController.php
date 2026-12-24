<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\AcademicYear;
use App\Models\Campus;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdmissionController extends Controller
{
    private const DOCUMENT_TYPES = ['birth_certificate', 'previous_report_card', 'vaccination_record'];

    /**
     * Public admission portal (new application)
     */
    public function create(Request $request)
    {
        $institutions = Institution::where('is_active', true)->orderBy('name')->get();
        $admission    = $this->draftInSession($request);

        return view('admissions.create', compact('institutions', 'admission'));
    }

    /**
     * Save step 1 – personal information
     */
    public function storeStep1(Request $request)
    {
        $data = $request->validate([
            'institution_id'  => ['required', Rule::exists('institutions', 'id')->where('is_active', true)],
            'full_name'       => 'required|string|max:255',
            'email'           => 'required|email|max:255',
            'phone'           => 'nullable|string|max:20',
            'date_of_birth'   => 'nullable|date|before:today',
            'gender'          => 'nullable|in:male,female,other',
            'nationality'     => 'nullable|string|max:100',
        ]);

        $admission = $this->draftInSession($request) ?? new Admission(['status' => 'draft']);

        // Grades, years and campuses belong to one school, so a change of school clears them.
        if ($admission->exists && $admission->institution_id !== (int) $data['institution_id']) {
            $admission->fill(['grade_level_id' => null, 'academic_year_id' => null, 'campus_id' => null]);
        }

        $admission->fill($data + ['current_step' => 2])->save();
        $request->session()->put('admission_id', $admission->id);

        return redirect()->route('admissions.step2', $admission);
    }

    /**
     * Step 2 – academic and guardian information
     */
    public function step2(Request $request, Admission $admission)
    {
        $this->ensureOwnDraft($request, $admission);

        $gradeLevels  = GradeLevel::where('institution_id', $admission->institution_id)->orderBy('order')->get();
        $academicYears= AcademicYear::where('institution_id', $admission->institution_id)->orderByDesc('start_date')->get();
        $campuses     = Campus::where('institution_id', $admission->institution_id)->orderBy('id')->get();
        return view('admissions.step2', compact('admission', 'gradeLevels', 'academicYears', 'campuses'));
    }

    public function storeStep2(Request $request, Admission $admission)
    {
        $this->ensureOwnDraft($request, $admission);

        $inSchool = fn (string $table) => Rule::exists($table, 'id')->where('institution_id', $admission->institution_id);

        $data = $request->validate([
            'campus_id'        => ['required', $inSchool('campuses')],
            'grade_level_id'   => ['required', $inSchool('grade_levels')],
            'academic_year_id' => ['required', $inSchool('academic_years')],
            'previous_school'  => 'nullable|string|max:255',
            'address'          => 'nullable|string|max:255',
            'guardian_name'    => 'required|string|max:255',
            'guardian_phone'   => 'required|string|max:20',
            // Student and guardian each get an account, so they need different emails.
            'guardian_email'   => ['nullable', 'email', 'max:255', Rule::notIn([$admission->email])],
            'guardian_relation'=> 'required|string|max:50',
        ], [
            'guardian_email.not_in' => 'Use a different email from the student. Each of them gets their own account.',
        ]);

        $admission->update($data + ['current_step' => 3]);

        return redirect()->route('admissions.step3', $admission);
    }

    /**
     * Step 3 – documents
     */
    public function step3(Request $request, Admission $admission)
    {
        $this->ensureOwnDraft($request, $admission);

        if ($admission->current_step < 3) {
            return redirect()->route('admissions.step2', $admission);
        }

        $admission->load('gradeLevel');
        return view('admissions.step3', compact('admission'));
    }

    public function storeStep3(Request $request, Admission $admission)
    {
        $this->ensureOwnDraft($request, $admission);
        abort_if($admission->current_step < 3, 422, 'Complete step 2 first.');

        $request->validate([
            'documents'   => ['required', 'array:' . implode(',', self::DOCUMENT_TYPES)],
            'documents.*' => 'file|max:5120|mimes:pdf,jpg,jpeg,png',
            'agree_terms' => 'accepted',
        ], [
            'documents.required' => 'Upload at least one document.',
        ]);

        // Kept on the private disk: these are identity papers of children.
        foreach ($request->file('documents') as $type => $file) {
            $admission->documents()->create([
                'document_type' => $type,
                'file_path'     => $file->store("admissions/{$admission->id}", 'local'),
                'original_name' => $file->getClientOriginalName(),
            ]);
        }

        $admission->update(['status' => 'submitted']);

        $request->session()->forget('admission_id');
        $request->session()->put('submitted_admission_id', $admission->id);

        return redirect()->route('admissions.submitted', $admission);
    }

    public function submitted(Request $request, Admission $admission)
    {
        abort_unless($request->session()->get('submitted_admission_id') === $admission->id, 404);
        return view('admissions.submitted', compact('admission'));
    }

    private function draftInSession(Request $request): ?Admission
    {
        return Admission::where('status', 'draft')->find($request->session()->get('admission_id'));
    }

    /** Applicants have no account, so the browser session is what ties them to their draft. */
    private function ensureOwnDraft(Request $request, Admission $admission): void
    {
        abort_unless(
            $request->session()->get('admission_id') === $admission->id && $admission->status === 'draft',
            404
        );
    }

    // ── Admin Management ───────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $query = Admission::forStaff(Auth::user())
            ->with(['gradeLevel', 'academicYear', 'campus']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        } else {
            $query->where('status', '!=', 'draft');
        }
        if ($search = $request->query('search')) {
            $query->where(fn($q) => $q->where('full_name','like',"%{$search}%")->orWhere('email','like',"%{$search}%")->orWhere('application_number','like',"%{$search}%"));
        }

        $admissions = $query->latest()->paginate(20);
        $statusCounts = Admission::forStaff(Auth::user())
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return view('admissions.index', compact('admissions', 'statusCounts'));
    }

    public function show(Admission $admission)
    {
        $this->ensureInScope($admission);
        $admission->load(['gradeLevel','academicYear','campus','documents','reviewedBy']);
        return view('admissions.show', compact('admission'));
    }

    public function downloadDocument(Admission $admission, AdmissionDocument $document)
    {
        $this->ensureInScope($admission);

        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function updateStatus(Request $request, Admission $admission)
    {
        $this->ensureInScope($admission);
        abort_if(in_array($admission->status, ['draft', 'enrolled'], true), 422, 'This application cannot be reviewed.');

        $data = $request->validate([
            'status'  => 'required|in:under_review,accepted,rejected,waitlisted',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $admission->update($data + ['reviewed_by' => Auth::id(), 'reviewed_at' => now()]);

        return back()->with('success', 'Application marked as ' . str_replace('_', ' ', $data['status']) . '.');
    }

    /** Create the student account, and the guardian account when an email was given. */
    public function enroll(Admission $admission)
    {
        $this->ensureInScope($admission);
        abort_unless($admission->status === 'accepted', 422, 'Accept the application before enrolling the student.');

        if (User::where('email', $admission->email)->exists()) {
            return back()->withErrors(['email' => "An account already uses {$admission->email}."]);
        }

        $guardianUser = $admission->guardian_email ? User::where('email', $admission->guardian_email)->first() : null;

        // An existing parent is linked to the new child. Any other account is a clash.
        if ($guardianUser && !($guardianUser->guardian && $guardianUser->institution_id === $admission->institution_id)) {
            return back()->withErrors(['guardian_email' => "{$admission->guardian_email} belongs to an account that is not a parent at this school."]);
        }

        $newUsers = DB::transaction(function () use ($admission, $guardianUser) {
            $newUsers = [$studentUser = $this->createAccount($admission, 'student', [
                'name'          => $admission->full_name,
                'email'         => $admission->email,
                'phone'         => $admission->phone,
                'gender'        => $admission->gender,
                'date_of_birth' => $admission->date_of_birth,
                'nationality'   => $admission->nationality,
                'address'       => $admission->address,
            ])];

            $student = Student::create([
                'user_id'        => $studentUser->id,
                'institution_id' => $admission->institution_id,
                'campus_id'      => $admission->campus_id,
                'grade_level_id' => $admission->grade_level_id,
                'student_id'     => 'STU-' . str_pad($studentUser->id, 6, '0', STR_PAD_LEFT),
                'admission_date' => today(),
            ]);

            if ($admission->guardian_email && !$guardianUser) {
                $newUsers[] = $guardianUser = $this->createAccount($admission, 'parent', [
                    'name'  => $admission->guardian_name,
                    'email' => $admission->guardian_email,
                    'phone' => $admission->guardian_phone,
                ]);
                $guardianUser->guardian()->create([
                    'relation'        => $admission->guardian_relation,
                    'emergency_phone' => $admission->guardian_phone,
                ]);
            }

            $guardianUser?->guardian()->first()->students()->attach($student->id, ['is_primary' => true]);

            $admission->update(['status' => 'enrolled']);

            return $newUsers;
        });

        $sent = collect($newUsers)->map->sendInvitation()->every(fn ($ok) => $ok);

        return back()->with($sent
            ? ['success' => 'Student enrolled. Invitations were sent by email.']
            : ['error' => 'Student enrolled, but an invitation email could not be sent. Check the mail settings, then use Send invitation on the Users page.']);
    }

    private function createAccount(Admission $admission, string $role, array $details): User
    {
        return User::create($details + [
            'password'       => Hash::make(str()->random(40)),
            'institution_id' => $admission->institution_id,
            'role_id'        => Role::where('slug', $role)->firstOrFail()->id,
            'is_active'      => true,
        ]);
    }
}
