<?php

namespace App\Http\Controllers;

use App\Models\BookReceipt;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DailyAttendance;
use App\Models\ExamPaper;
use App\Models\OfflineCounter;
use App\Models\Payment;
use App\Models\Semester;
use App\Models\Student;
use App\Services\ExamMarks;
use App\Services\OfflineEntries;
use App\Services\OfflineFees;
use App\Services\OfflinePack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Gives a device what it needs to work without internet, and takes in the work it did. The browser side is in resources/js/offline. */
class OfflineController extends Controller
{
    /** The page itself holds nothing about the school. It shows what the device keeps. */
    public function show()
    {
        return view('offline', ['campuses' => Auth::user()->can('fees.manage') ? $this->campuses() : collect()]);
    }

    /** Asked before sending: is there a connection, who is signed in, and a fresh form token. */
    public function status(): JsonResponse
    {
        return $this->answer(['user_id' => Auth::id(), 'token' => csrf_token()]);
    }

    public function pack(Request $request, OfflinePack $pack): JsonResponse
    {
        $device  = $request->validate(['device' => 'required|uuid'])['device'];
        $counter = Auth::user()->can('fees.manage')
            ? OfflineCounter::forStaff(Auth::user())->where('device', $device)->orderByRaw('stopped_at is null desc')->latest('updated_at')->first()
            : null;
        $counter?->update(['last_seen_at' => now()]);

        return $this->answer($pack->for(Auth::user(), $counter));
    }

    public function chooseCounter(Request $request, OfflineFees $fees): JsonResponse
    {
        $data = $request->validate([
            'device'    => 'required|uuid',
            'campus_id' => ['required', Rule::in($this->campuses()->modelKeys())],
            'name'      => 'required|string|max:60',
            'replace'   => 'boolean',
        ], attributes: ['name' => 'name of this computer', 'campus_id' => 'campus']);
        // One computer, one campus.
        OfflineCounter::where('institution_id', Auth::user()->institution_id)->where('device', $data['device'])->where('campus_id', '!=', $data['campus_id'])->active()->update(['stopped_at' => now()]);

        return $this->answer(['id' => $fees->choose(Auth::user(), (int) $data['campus_id'], $data['device'], $data['name'], $data['replace'] ?? false)->id]);
    }

    public function saveRegister(Request $request, ClassSection $section, OfflineEntries $entries): JsonResponse
    {
        abort_unless($section->registerIsKeptBy(Auth::user()), 403, 'You no longer keep the register of this class.');
        $data = $request->validate(['date' => ['required', ...$section->registerDateRules()]] + DailyAttendance::RULES + $this->copyRules());

        return $this->saved($entries->saveRegister($section, Carbon::parse($data['date'])->startOfDay(), $data['status'], $data['remarks'] ?? [],
            (string) $data['seen'], $data['replace'] ?? false, Auth::user()));
    }

    public function saveDiary(Request $request, Course $course, OfflineEntries $entries): JsonResponse
    {
        $semester = Semester::currentFor(Auth::user()->institution_id);
        abort_unless($this->teachesCourse($course) && $semester && $course->semester_id === $semester->id, 403, 'You no longer teach this course.');
        $data = $request->validate([
            'date'      => ['required', 'date', 'before_or_equal:today', 'after_or_equal:' . $semester->start_date->toDateString()],
            'classwork' => 'nullable|string|max:2000',
            'homework'  => 'nullable|string|max:2000',
        ] + $this->copyRules());

        return $this->saved($entries->saveDiary($course, Carbon::parse($data['date'])->startOfDay(), $data['classwork'] ?? null, $data['homework'] ?? null,
            (string) $data['seen'], $data['replace'] ?? false, Auth::user()));
    }

    public function saveMarks(Request $request, ExamPaper $paper, ClassSection $section, OfflineEntries $entries, ExamMarks $marks): JsonResponse
    {
        $this->ensureSameInstitution($paper->exam->institution_id);
        abort_unless($paper->grade_level_id === $section->grade_level_id && $section->academic_year_id === $paper->exam->academic_year_id, 404);
        abort_unless($marks->mayEnter(Auth::user(), $paper, $section), 403, 'You no longer teach this class.');
        abort_if($marks->isLocked($paper->exam, Auth::user()), 403, 'Results are published. Ask the office to correct marks.');
        $data = $request->validate(ExamMarks::rules($paper) + ['listed' => 'required|array', 'listed.*' => 'integer'] + $this->copyRules(),
            ['marks.*' => "Marks must be from 0 to {$paper->total_marks}."]);

        return $this->saved($entries->saveMarks($paper, $section, $data['marks'] ?? [], $data['absent'] ?? [], array_map('intval', $data['listed']),
            (string) $data['seen'], $data['replace'] ?? false, Auth::user()));
    }

    /** Only a payment that makes no sense at all is refused, and then it stays on the computer. */
    public function savePayment(Request $request, OfflineFees $fees): JsonResponse
    {
        $data = $request->validate([
            'uuid'          => 'required|uuid',
            'counter_id'    => 'required|integer',
            'number'        => 'required|integer|min:1|max:999999999',
            'student_id'    => 'required|integer',
            'student'       => 'required|string|max:255',
            'invoice_ids'   => 'required|array|max:100',
            'invoice_ids.*' => 'integer|distinct',
            'bills'         => 'required|array|max:100',
            'bills.*'       => 'string|max:255',
            'amount'        => 'required|numeric|decimal:0,2|min:0.01|max:9999999999',
            'method'        => ['required', Rule::in(array_keys(Payment::OFFICE_METHODS))],
            'reference'     => 'nullable|string|max:80',
            'book_number'   => BookReceipt::RULES,
            'taken_at'      => 'required|date',
            'cancelled'     => 'nullable|string|max:255',
        ]);
        // A computer that was replaced meanwhile may still send what it took before.
        $counter = OfflineCounter::forStaff(Auth::user())->find($data['counter_id']);
        abort_unless($counter !== null, 403, 'This computer is not a fee counter of your campus.');
        $student = Student::forStaff(Auth::user())->find($data['student_id']);

        $payment = $fees->receive($counter, $student, ['invoice_ids' => array_map('intval', $data['invoice_ids']), 'number' => (int) $data['number'],
            'amount' => (float) $data['amount'], 'book_number' => isset($data['book_number']) ? (int) $data['book_number'] : null] + $data + ['reference' => null, 'cancelled' => null], Auth::user());
        $counter->update(['last_seen_at' => now()]);

        return $this->answer(['saved' => true, 'look' => $payment->needs_look ? $payment->problem : null]);
    }

    /** "seen" is the code of what the device last saw, and "replace" is the person's choice to overwrite newer work. */
    private function copyRules(): array
    {
        return ['seen' => 'present|nullable|string|max:32', 'replace' => 'boolean'];
    }

    private function saved(?string $conflict): JsonResponse
    {
        return $this->answer(['saved' => $conflict === null, 'conflict' => $conflict]);
    }

    private function answer(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store');
    }
}
