<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class AdmissionController extends Controller
{
    /**
     * Public admission portal (new application)
     */
    public function create(Request $request)
    {
        $institution  = null;
        $gradeLevels  = collect();
        $academicYears= collect();

        if ($institutionId = $request->query('institution')) {
            $institution   = \App\Models\Institution::find($institutionId);
            $gradeLevels   = GradeLevel::where('institution_id', $institutionId)->orderBy('order')->get();
            $academicYears = AcademicYear::where('institution_id', $institutionId)->where('is_current', true)->get();
        }

        return view('admissions.create', compact('institution', 'gradeLevels', 'academicYears'));
    }

    /**
     * Save step 1 – personal information
     */
    public function storeStep1(Request $request)
    {
        $data = $request->validate([
            'institution_id'  => 'required|exists:institutions,id',
            'full_name'       => 'required|string|max:255',
            'email'           => 'required|email|max:255',
            'phone'           => 'nullable|string|max:20',
            'date_of_birth'   => 'nullable|date',
            'gender'          => 'nullable|in:male,female,other',
            'nationality'     => 'nullable|string|max:100',
            'address'         => 'nullable|string|max:500',
        ]);

        $admissionId = $request->session()->get('admission_id');

        if ($admissionId) {
            $admission = Admission::findOrFail($admissionId);
            $admission->update(array_merge($data, ['current_step' => 2]));
        } else {
            $admission = Admission::create(array_merge($data, ['status' => 'draft', 'current_step' => 2]));
            $request->session()->put('admission_id', $admission->id);
        }

        return redirect()->route('admissions.step2', $admission->id);
    }

    /**
     * Step 2 – academic information
     */
    public function step2(Admission $admission)
    {
        $gradeLevels  = GradeLevel::where('institution_id', $admission->institution_id)->orderBy('order')->get();
        $academicYears= AcademicYear::where('institution_id', $admission->institution_id)->get();
        return view('admissions.step2', compact('admission', 'gradeLevels', 'academicYears'));
    }

    public function storeStep2(Request $request, Admission $admission)
    {
        $data = $request->validate([
            'grade_level_id'   => 'required|exists:grade_levels,id',
            'academic_year_id' => 'required|exists:academic_years,id',
            'previous_school'  => 'nullable|string|max:255',
            'previous_gpa'     => 'nullable|numeric|min:0|max:10',
            'guardian_name'    => 'required|string|max:255',
            'guardian_phone'   => 'required|string|max:20',
            'guardian_email'   => 'nullable|email|max:255',
            'guardian_relation'=> 'required|string|max:50',
        ]);

        $admission->update(array_merge($data, ['current_step' => 3]));

        return redirect()->route('admissions.step3', $admission->id);
    }

    /**
     * Step 3 – documents
     */
    public function step3(Admission $admission)
    {
        $documents = $admission->documents()->get();
        return view('admissions.step3', compact('admission', 'documents'));
    }

    public function storeStep3(Request $request, Admission $admission)
    {
        $request->validate([
            'documents'          => 'required|array|min:1',
            'documents.*.type'   => 'required|string',
            'documents.*.file'   => 'required|file|max:5120|mimes:pdf,jpg,jpeg,png',
        ]);

        foreach ($request->file('documents') as $doc) {
            $path = $doc['file']->store("admissions/{$admission->id}", 'public');
            AdmissionDocument::create([
                'admission_id'  => $admission->id,
                'document_type' => $doc['type'],
                'file_path'     => $path,
                'original_name' => $doc['file']->getClientOriginalName(),
            ]);
        }

        $admission->update(['status' => 'submitted', 'current_step' => 3]);

        // Clear session
        $request->session()->forget('admission_id');

        return redirect()->route('admissions.submitted', $admission->id);
    }

    public function submitted(Admission $admission)
    {
        return view('admissions.submitted', compact('admission'));
    }

    // ── Admin Management ───────────────────────────────────────────────────────

    public function index(Request $request)
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $query = Admission::where('institution_id', Auth::user()->institution_id)
            ->with(['gradeLevel', 'academicYear']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $query->where(fn($q) => $q->where('full_name','like',"%{$search}%")->orWhere('email','like',"%{$search}%")->orWhere('application_number','like',"%{$search}%"));
        }

        $admissions = $query->latest()->paginate(20);
        $statusCounts = Admission::where('institution_id', Auth::user()->institution_id)
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return view('admissions.index', compact('admissions', 'statusCounts'));
    }

    public function show(Admission $admission)
    {
        $this->authorize('view', $admission);
        $admission->load(['gradeLevel','academicYear','documents','reviewedBy']);
        return view('admissions.show', compact('admission'));
    }

    public function updateStatus(Request $request, Admission $admission)
    {
        $this->authorize('update', $admission);

        $data = $request->validate([
            'status'  => 'required|in:under_review,accepted,rejected,waitlisted',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $admission->update(array_merge($data, [
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]));

        // If accepted, optionally create student account
        if ($data['status'] === 'accepted' && $request->boolean('create_account')) {
            $this->enrollStudent($admission);
        }

        return back()->with('success', "Application status updated to {$data['status']}.");
    }

    private function enrollStudent(Admission $admission): void
    {
        DB::transaction(function () use ($admission) {
            $role = Role::where('slug', 'student')->first();

            $user = User::create([
                'name'           => $admission->full_name,
                'email'          => $admission->email,
                'phone'          => $admission->phone,
                'password'       => Hash::make(str()->random(12)),
                'institution_id' => $admission->institution_id,
                'role_id'        => $role?->id,
                'gender'         => $admission->gender,
                'date_of_birth'  => $admission->date_of_birth,
                'nationality'    => $admission->nationality,
            ]);

            Student::create([
                'user_id'        => $user->id,
                'institution_id' => $admission->institution_id,
                'grade_level_id' => $admission->grade_level_id,
                'student_id'     => 'STU-' . str_pad($user->id, 6, '0', STR_PAD_LEFT),
                'admission_date' => today(),
            ]);

            $admission->update(['status' => 'enrolled']);
        });
    }
}
