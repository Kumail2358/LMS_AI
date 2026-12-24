<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Institution;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CertificateController extends Controller
{
    public function index(Request $request)
    {
        $data      = $request->validate(['student' => 'nullable|string|max:100', 'search' => 'nullable|string|max:100']);
        $templates = CertificateTemplate::where('institution_id', Auth::user()->institution_id)->orderBy('id')->get();

        // Students who have left are found too, because they are the ones who ask for a leaving certificate.
        $students = isset($data['student']) ? Student::forStaff(Auth::user())->with(['user', 'gradeLevel'])
            ->where(fn ($q) => $q->where('student_id', 'like', "%{$data['student']}%")->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$data['student']}%")))
            ->latest('id')->limit(20)->get() : null;

        $certificates = Certificate::forStaff(Auth::user())
            ->when($data['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('student_name', 'like', "%{$search}%")
                ->when(preg_match('/^(?:c-?)?0*(\d{1,9})$/i', trim($search), $match), fn ($q) => $q->orWhere('number', (int) $match[1]))))
            ->latest('number')->paginate(25)->withQueryString();

        return view('certificates.index', compact('templates', 'students', 'certificates'));
    }

    public function create(Student $student, CertificateTemplate $template)
    {
        $this->ensureInScope($student);
        $this->ensureSameInstitution($template->institution_id);

        return view('certificates.create', [
            'student'  => $student->load(['user', 'gradeLevel', 'guardians.user', 'institution']),
            'template' => $template,
            'owesFees' => $student->invoices()->unpaid()->exists(),
        ]);
    }

    public function store(Request $request, Student $student, CertificateTemplate $template)
    {
        $this->ensureInScope($student);
        $this->ensureSameInstitution($template->institution_id);
        $data = $request->validate([
            'body'      => ['required', 'string', 'max:5000', 'not_regex:/\[[^\]]*\]/'],
            'issued_on' => 'required|date|before_or_equal:today',
        ], ['body.not_regex' => 'Replace everything in [square brackets] before issuing.']);

        $certificate = DB::transaction(function () use ($data, $student, $template) {
            // Locked so two people issuing at once get different numbers.
            Institution::whereKey($student->institution_id)->lockForUpdate()->first();

            $details = ['title' => $template->title, 'body' => str_replace("\r\n", "\n", $data['body'])];

            // Pressing Issue twice gives the same certificate, not a second number.
            return Certificate::where('student_id', $student->id)->where($details)->whereDate('issued_on', $data['issued_on'])->valid()->first()
                ?? Certificate::create($details + [
                    'institution_id' => $student->institution_id,
                    'campus_id'      => $student->campus_id,
                    'student_id'     => $student->id,
                    'student_name'   => $student->name,
                    'number'         => Certificate::where('institution_id', $student->institution_id)->max('number') + 1,
                    'issued_on'      => $data['issued_on'],
                    'issued_by'      => Auth::id(),
                ]);
        });

        return redirect()->route('admin.certificates.show', $certificate)->with('success', "Certificate {$certificate->serial} issued.");
    }

    public function show(Certificate $certificate)
    {
        abort_unless($certificate->isInScopeOf(Auth::user()), 403);

        return view('certificates.show', ['certificate' => $certificate->load(['issuer', 'canceller'])]);
    }

    public function print(Certificate $certificate)
    {
        abort_unless($certificate->isInScopeOf(Auth::user()), 403);

        return view('certificates.print', ['certificate' => $certificate->load(['institution', 'campus'])]);
    }

    public function cancel(Request $request, Certificate $certificate)
    {
        abort_unless($certificate->isInScopeOf(Auth::user()), 403);
        $data = $request->validate(['cancel_reason' => 'required|string|max:255'], ['cancel_reason.required' => 'Say why the certificate is cancelled.']);

        $done = Certificate::whereKey($certificate->id)->valid()->update(['cancelled_at' => now(), 'cancelled_by' => Auth::id()] + $data);

        return back()->with($done ? 'success' : 'error', $done ? "Certificate {$certificate->serial} was cancelled." : 'This certificate was already cancelled.');
    }
}
