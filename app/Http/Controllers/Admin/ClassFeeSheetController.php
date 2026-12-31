<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Services\ClassFeeSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** One class's fees, month by month, on one page. */
class ClassFeeSheetController extends Controller
{
    public function __construct(private ClassFeeSheet $sheet) {}

    public function index(Request $request)
    {
        return view('fees.class-sheet', $this->data($request));
    }

    public function print(Request $request)
    {
        $data = $this->data($request);
        abort_unless($data['class'], 404);

        return view('fees.class-sheet-print', $data);
    }

    /** Laid out like the office's own sheet: amounts on one line, receipt numbers on the line below, X for unpaid. */
    public function download(Request $request)
    {
        $data = $this->data($request);
        abort_unless($data['class'], 404);

        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Fees');
        $text  = fn (int $column, int $line, ?string $value) => $sheet->setCellValueExplicit([$column, $line], (string) $value, DataType::TYPE_STRING);
        $sheet->setCellValue('A1', "{$data['title']}, {$data['months']->first()->format('F Y')} to {$data['months']->last()->format('F Y')}");
        $sheet->fromArray(['#', 'Admission no', 'Name', 'Parent', 'Tuition', ...$data['months']->map->format('M Y'), 'Months owed', 'Owed from earlier', 'Total owed'], null, 'A2');
        $end  = 5 + $data['months']->count();
        $line = 3;

        foreach ($data['rows'] as $index => $row) {
            $sheet->setCellValue([1, $line], $index + 1);
            // As text, so no name can run as a formula.
            foreach ([$row['student']->student_id, $row['student']->user->name, $row['parent'], $row['student']->tuition_discount_label ?: 'Full fee'] as $column => $value) {
                $text($column + 2, $line, $value);
            }
            foreach ($row['cells']->values() as $column => $cell) {
                if ($cell) {
                    // A month a scholarship covers in full has nothing paid and nothing owed.
                    $cell['paid'] > 0 || $cell['due'] <= 0 ? $sheet->setCellValue([$column + 6, $line], $cell['paid']) : $text($column + 6, $line, 'X');
                    $text($column + 6, $line + 1, implode(', ', $cell['receipts']) . ($cell['paid'] > 0 && $cell['due'] > 0 ? " (owes {$cell['due']})" : ''));
                }
            }
            $sheet->fromArray([$row['months'], $row['earlier'], $row['due']], null, $sheet->getCell([$end + 1, $line])->getCoordinate(), true);
            $line += 2;
        }

        $sheet->setCellValue([3, $line], 'Received');
        $sheet->setCellValue([3, $line + 1], 'Still owed');
        foreach ($data['totals']->values() as $column => $total) {
            $sheet->setCellValue([$column + 6, $line], $total['paid']);
            $sheet->setCellValue([$column + 6, $line + 1], $total['due']);
        }
        $sheet->setCellValue([$end + 2, $line + 1], $data['earlier']);
        $sheet->setCellValue([$end + 3, $line + 1], $data['due']);

        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '2')->getFont()->setBold(true);
        $sheet->getStyle("A{$line}:" . $sheet->getHighestColumn() . ($line + 1))->getFont()->setBold(true);
        foreach (range(2, $end + 3) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth($column === 3 || $column === 4 ? 26 : 13);
        }
        $sheet->freezePane('D3');

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'fees-' . Str::slug($data['title']) . '-' . $data['months']->first()->format('Y') . '.xlsx');
    }

    /** The class, year and rows to show. Without a choice it is the class opened last, then the first one. */
    private function data(Request $request): array
    {
        $user  = Auth::user();
        $years = AcademicYear::where('institution_id', $user->institution_id)->orderByDesc('start_date')->get();
        $year  = $years->firstWhere('id', $request->integer('year')) ?? $years->firstWhere('is_current', true) ?? $years->first();

        $grades   = GradeLevel::where('institution_id', $user->institution_id)
            ->whereIn('id', Student::forStaff($user)->select('grade_level_id'))->orderBy('order')->get();
        $sections = ClassSection::forStaff($user)->where('academic_year_id', $year?->id)->with(['gradeLevel', 'campus'])->get()
            ->sortBy([['gradeLevel.order', 'asc'], ['name', 'asc']]);
        $several  = $sections->unique('campus_id')->count() > 1;

        $classes = $grades->mapWithKeys(fn (GradeLevel $grade) => ["g{$grade->id}" => $grade->name])
            ->union($sections->mapWithKeys(fn (ClassSection $section) => ["s{$section->id}" =>
                "{$section->gradeLevel?->name} {$section->name}" . ($several ? ", {$section->campus?->name}" : '')]));
        $key = collect([$request->query('class'), $request->session()->get('fee_sheet'), $classes->keys()->first()])
            ->first(fn ($key) => is_string($key) && $classes->has($key));

        $class = match (true) {
            $key === null    => null,
            $key[0] === 'g'  => $grades->find(substr($key, 1)),
            default          => $sections->find(substr($key, 1)),
        };
        $months = ClassFeeSheet::months($year);

        if ($key) {
            $request->session()->put('fee_sheet', $key);
        }

        return [
            'years' => $years, 'year' => $year, 'class' => $class, 'key' => $key, 'title' => $key ? $classes[$key] : '',
            'grades' => $classes->filter(fn ($name, $key) => $key[0] === 'g'), 'sections' => $classes->filter(fn ($name, $key) => $key[0] === 's'),
            'months' => $months,
        ] + ($class ? $this->sheet->build($user, $class, $months) : ['rows' => collect(), 'totals' => collect(), 'earlier' => 0, 'due' => 0]);
    }
}
