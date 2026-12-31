<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\AcademicYear;
use App\Models\Campus;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\User;
use App\Services\FamilyService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdmissionController extends Controller
{
    private const DOCUMENT_TYPES = ['birth_certificate', 'previous_report_card', 'vaccination_record'];

    private const STUDENT_RULES = [
        'full_name'     => 'required|string|max:255',
        'phone'         => 'nullable|string|max:20',
        'date_of_birth' => 'nullable|date|before:today',
        'gender'        => 'nullable|in:male,female,other',
        'nationality'   => 'nullable|string|max:100',
    ];

    private const MESSAGES = [
        'guardian_email.not_in' => 'Use a different email from the student. Each of them gets their own account.',
    ];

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
            'email'           => 'required|email|max:255',
            ...self::STUDENT_RULES,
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

        $data = $request->validate($this->schoolAndGuardianRules($admission->institution_id, $admission->email), self::MESSAGES);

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
            ...$this->documentRules('required'),
            'agree_terms' => 'accepted',
        ], [
            'documents.required' => 'Upload at least one document.',
        ]);

        $this->storeDocuments($request, $admission);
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

    private function schoolAndGuardianRules(int $institutionId, ?string $studentEmail): array
    {
        $inSchool = fn (string $table) => Rule::exists($table, 'id')->where('institution_id', $institutionId);

        return [
            'campus_id'         => ['required', $inSchool('campuses')],
            'grade_level_id'    => ['required', $inSchool('grade_levels')],
            'academic_year_id'  => ['required', $inSchool('academic_years')],
            'previous_school'   => 'nullable|string|max:255',
            'address'           => 'nullable|string|max:255',
            'guardian_name'     => 'required|string|max:255',
            'guardian_phone'    => 'required|string|max:20',
            // Student and guardian each get an account, so they need different emails.
            'guardian_email'    => ['nullable', 'email', 'max:255', Rule::notIn([$studentEmail])],
            'guardian_relation' => 'required|string|max:50',
        ];
    }

    private function documentRules(string $presence): array
    {
        return [
            'documents'   => [$presence, 'array:' . implode(',', self::DOCUMENT_TYPES)],
            'documents.*' => 'file|max:5120|mimes:pdf,jpg,jpeg,png',
        ];
    }

    /** Kept on the private disk: these are identity papers of children. */
    private function storeDocuments(Request $request, Admission $admission): void
    {
        foreach ($request->file('documents', []) as $type => $file) {
            $admission->documents()->create([
                'document_type' => $type,
                'file_path'     => $file->store("admissions/{$admission->id}", 'local'),
                'original_name' => $file->getClientOriginalName(),
            ]);
        }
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

    /** A request typed in by the office, for a family that walks in or phones. */
    public function createByStaff()
    {
        $school = Auth::user()->institution_id;

        return view('admissions.staff-create', [
            'campuses'      => $this->campuses(),
            'gradeLevels'   => GradeLevel::where('institution_id', $school)->orderBy('order')->get(),
            'academicYears' => AcademicYear::where('institution_id', $school)->orderByDesc('start_date')->get(),
        ]);
    }

    public function storeByStaff(Request $request)
    {
        $user  = Auth::user();
        $email = $request->validate(['email' => 'nullable|email|max:255'])['email'] ?? null;
        $data  = ['email' => $email] + $request->validate([
            ...self::STUDENT_RULES,
            ...$this->schoolAndGuardianRules($user->institution_id, $email),
            // Staff of one campus enter requests for that campus only.
            'campus_id' => ['required', Rule::in($this->campuses()->modelKeys())],
            ...$this->documentRules('nullable'),
        ], self::MESSAGES);

        $admission = DB::transaction(function () use ($request, $data, $user) {
            $admission = Admission::create(Arr::except($data, 'documents') + [
                'institution_id' => $user->institution_id,
                'status'         => 'submitted',
                'current_step'   => 3,
                'entered_by'     => $user->id,
            ]);
            $this->storeDocuments($request, $admission);

            return $admission;
        });

        return redirect()->route('admin.admissions.show', $admission)
            ->with('success', "Request {$admission->application_number} added for {$admission->full_name}.");
    }

    public function show(Admission $admission, FamilyService $families)
    {
        $this->ensureInScope($admission);
        $admission->load(['gradeLevel','academicYear','campus','documents','reviewedBy','enteredBy']);

        // Shown before enrolling, because unrelated families sometimes share a phone number.
        $knownParent = $admission->status === 'accepted'
            ? $families->findGuardian($admission->institution_id, $admission->guardian_email, $admission->guardian_phone)
            : null;

        return view('admissions.show', compact('admission', 'knownParent'));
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
    public function enroll(Admission $admission, FamilyService $families)
    {
        $this->ensureInScope($admission);
        abort_unless($admission->status === 'accepted', 422, 'Accept the application before enrolling the student.');

        if ($admission->email && User::where('email', $admission->email)->exists()) {
            return back()->withErrors(['email' => "An account already uses {$admission->email}."]);
        }

        // An existing parent is linked to the new child. Any other account is a clash.
        if ($families->emailClashes($admission->institution_id, $admission->guardian_email)) {
            return back()->withErrors(['guardian_email' => "{$admission->guardian_email} belongs to an account that is not a parent at this school."]);
        }

        $newUsers = DB::transaction(function () use ($admission, $families) {
            $student = $families->createStudent($admission->institution_id, $admission->campus_id, [
                'name'          => $admission->full_name,
                'email'         => $admission->email,
                'phone'         => $admission->phone,
                'gender'        => $admission->gender,
                'date_of_birth' => $admission->date_of_birth,
                'nationality'   => $admission->nationality,
                'address'       => $admission->address,
            ], ['grade_level_id' => $admission->grade_level_id]);

            $guardian = $families->linkGuardian($student, [
                'name'     => $admission->guardian_name,
                'relation' => $admission->guardian_relation,
                'phone'    => $admission->guardian_phone,
                'email'    => $admission->guardian_email,
            ]);

            $admission->update(['status' => 'enrolled']);

            // Only new accounts with an email need an invitation.
            return array_filter([$student->user, $guardian->user], fn (User $user) => $user->email
                && ($user->is($student->user) || $guardian->wasRecentlyCreated));
        });

        if (!$newUsers) {
            return back()->with('success', 'Student enrolled. No invitation was sent, because there is no new account with an email.');
        }

        $sent = collect($newUsers)->map->sendInvitation()->every(fn ($ok) => $ok);

        return back()->with($sent
            ? ['success' => 'Student enrolled. Invitations were sent by email.']
            : ['error' => 'Student enrolled, but an invitation email could not be sent. Check the mail settings, then use Send invitation on the Users page.']);
    }
}
