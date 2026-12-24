<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradeLevel;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Students with fees past their due date. */
class DefaulterController extends Controller
{
    public function index(Request $request)
    {
        $defaulters = $this->defaulters($request);

        return view('fees.defaulters', [
            'defaulters'  => $defaulters,
            'campuses'    => $this->campuses(),
            'gradeLevels' => GradeLevel::where('institution_id', Auth::user()->institution_id)->orderBy('order')->get(),
        ]);
    }

    public function download(Request $request)
    {
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Defaulters');
        $sheet->fromArray(['Student', 'Admission no', 'Grade', 'Campus', 'Parent', 'Phone', 'Unpaid bills', 'Due since', 'Amount due']);

        foreach ($this->defaulters($request)->values() as $index => $row) {
            $line = $index + 2;
            foreach ([$row['student']->user->name, $row['student']->student_id, $row['student']->gradeLevel?->name, $row['student']->campus?->name,
                $row['guardian']?->user->name, $row['guardian']?->user->phone] as $column => $text) {
                // As text, so phones keep their zero and no name can run as a formula.
                $sheet->setCellValueExplicit([$column + 1, $line], (string) $text, DataType::TYPE_STRING);
            }
            $sheet->fromArray([$row['bills'], $row['since']->format('Y-m-d'), $row['due']], null, "G{$line}");
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'defaulters-' . today()->format('Y-m-d') . '.xlsx');
    }

    private function defaulters(Request $request): Collection
    {
        return Invoice::forStaff(Auth::user())->overdue()
            ->when($request->query('campus_id'), fn ($q, $id) => $q->where('campus_id', $id))
            ->when($request->query('grade_level_id'), fn ($q, $id) => $q->whereHas('student', fn ($q) => $q->where('grade_level_id', $id)))
            ->withPaid()
            ->with(['student.user', 'student.gradeLevel', 'student.campus', 'student.guardians.user'])
            ->get()
            ->groupBy('student_id')
            ->map(fn (Collection $invoices) => [
                'student'  => $invoices[0]->student,
                'guardian' => $invoices[0]->student->guardians->sortByDesc('pivot.is_primary')->first(),
                'bills'    => $invoices->count(),
                'since'    => $invoices->min('due_date'),
                'due'      => round($invoices->sum(fn (Invoice $invoice) => $invoice->amountDue()), 2),
            ])
            ->sortByDesc('due');
    }
}
