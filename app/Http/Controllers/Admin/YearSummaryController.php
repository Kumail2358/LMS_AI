<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FeeCollection;
use App\Services\FinanceReport;
use App\Support\FigureTable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Income by fee and expenses for each month of the money year, July to June, with a running balance and last year beside it. */
class YearSummaryController extends Controller
{
    public function __construct(private FeeCollection $collection, private FinanceReport $report) {}

    public function index(Request $request)
    {
        return view('expenses.year', $this->data($request));
    }

    public function download(Request $request)
    {
        $data = $this->data($request);

        return $data['table']->download($data['title']);
    }

    private function data(Request $request): array
    {
        $user     = Auth::user();
        $campuses = $this->campuses();
        $current  = today()->subMonthsNoOverflow(6)->year;
        $data     = $request->validate([
            'year'      => "nullable|integer|min:2000|max:{$current}",
            'campus_id' => ['nullable', Rule::in($campuses->modelKeys())],
        ]);
        $year     = (int) ($data['year'] ?? $current);
        $campusId = isset($data['campus_id']) ? (int) $data['campus_id'] : null;
        $from     = Carbon::create($year, 7);
        $to       = $from->copy()->addMonths(11)->endOfMonth();

        $rows     = $this->collection->between($user, $campusId, $from, $to);
        $columns  = FeeCollection::columns($user, $rows);
        $byMonth  = $rows->groupBy(fn (array $row) => substr($row['day'], 0, 7));
        $months   = $this->report->year($user, $to->copy(), $campusId);
        $before   = $this->report->year($user, $to->copy()->subYearNoOverflow(), $campusId);

        $balance = 0.0;
        $lines   = [];
        foreach ($months as $index => $month) {
            $started  = $month['month']->lte(today());
            $balance  = round($balance + $month['in'] - $month['out'], 2);
            $lines[]  = [
                $started ? [$month['month']->format('F Y'), route('admin.fees.day-book', array_filter(['month' => $month['month']->format('Y-m'), 'campus_id' => $campusId]))] : $month['month']->format('F Y'),
                // Months still to come stay empty.
                ...($started ? [...array_values(FeeCollection::totals($byMonth->get($month['month']->format('Y-m'), collect()), $columns)),
                    $month['in'], $month['out'], round($month['in'] - $month['out'], 2), $balance] : array_fill(0, count($columns) + 4, null)),
                $before[$index]['in'], $before[$index]['out'],
            ];
        }
        $sum = fn (array $months, string $part) => round(array_sum(array_column($months, $part)), 2);
        $in  = $sum($months, 'in');
        $out = $sum($months, 'out');

        return [
            'year' => $year, 'current' => $current, 'campuses' => $campuses, 'campusId' => $campusId, 'in' => $in, 'out' => $out,
            'title' => "Income and Expenses, July {$year} to June " . ($year + 1),
            'table' => new FigureTable(['Month', ...$columns, 'Income', 'Spent', 'Left over', 'Running balance', 'Income last year', 'Spent last year'], $lines,
                [['Total', ...array_values(FeeCollection::totals($rows, $columns)), $in, $out, round($in - $out, 2), $balance, $sum($before, 'in'), $sum($before, 'out')]]),
        ];
    }
}
