<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\FeeCollection;
use App\Services\FinanceReport;
use App\Support\FigureTable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The receipts of one day, or the days of one month, with the money divided by fee. */
class DayBookController extends Controller
{
    public function __construct(private FeeCollection $collection, private FinanceReport $report) {}

    public function index(Request $request)
    {
        return view('fees.day-book', $this->data($request));
    }

    public function download(Request $request)
    {
        $data = $this->data($request);

        return $data['table']->download($data['title']);
    }

    private function data(Request $request): array
    {
        $campuses = $this->campuses();
        $data     = $request->validate([
            'date'      => 'nullable|date_format:Y-m-d',
            'month'     => 'nullable|date_format:Y-m',
            'campus_id' => ['nullable', Rule::in($campuses->modelKeys())],
        ]);
        $campusId = isset($data['campus_id']) ? (int) $data['campus_id'] : null;
        $month    = isset($data['month']) ? Carbon::createFromFormat('!Y-m', $data['month']) : null;
        $day      = $month ? null : Carbon::parse($data['date'] ?? today());

        return [
            'campuses' => $campuses, 'campusId' => $campusId, 'day' => $day, 'month' => $month,
            'title'    => 'Day Book, ' . ($month ? $month->format('F Y') : $day->format('d M Y')),
        ] + ($month ? $this->month($month, $campusId) : $this->day($day, $campusId));
    }

    private function day(Carbon $day, ?int $campusId): array
    {
        $rows    = $this->collection->between(Auth::user(), $campusId, $day->copy()->startOfDay(), $day->copy()->endOfDay());
        $columns = FeeCollection::columns(Auth::user(), $rows);
        $rows->pluck('payment')->pipe(fn (Collection $payments) => (new Payment)->newCollection($payments->all()))
            ->load(['invoice.student.user', 'invoice.student.gradeLevel', 'invoice.feeType', 'bookReceipt', 'processedBy']);

        // One line for each receipt, however many months it covers.
        $lines = $rows->groupBy(fn (array $row) => $row['payment']->group_id ?? "p{$row['payment']->id}")->map(function (Collection $parts) use ($columns) {
            $payment = $parts[0]['payment'];
            $student = $payment->invoice->student;

            return [
                [$payment->receipt_label, route('fees.receipt', $payment)],
                (string) $student->student_id,
                [$student->user->name, route('fees.student', $student)],
                (string) $student->gradeLevel?->name,
                $parts->map(fn (array $part) => $part['payment']->invoice->billing_month?->format('M Y') ?? $part['payment']->invoice->title)->join(', '),
                ...array_map(fn (float $amount) => $amount ?: null, array_values(FeeCollection::totals($parts, $columns))),
                round($parts->sum(fn (array $part) => (float) $part['payment']->amount), 2),
                $payment->method_label,
                (string) $payment->processedBy?->name,
            ];
        })->values()->all();

        $totals = FeeCollection::totals($rows, $columns);

        return [
            'total'    => round(array_sum($totals), 2),
            'methods'  => $rows->pluck('payment')->groupBy('method_label')->map(fn ($payments) => round($payments->sum(fn ($payment) => (float) $payment->amount), 2)),
            'receipts' => count($lines),
            'table'    => new FigureTable(['Receipt', 'Admission no', 'Student', 'Class', 'Months', ...$columns, 'Total', 'Paid by', 'Received by'], $lines,
                [['Total', '', '', '', '', ...array_values($totals), round(array_sum($totals), 2), '', '']]),
        ];
    }

    private function month(Carbon $month, ?int $campusId): array
    {
        $user    = Auth::user();
        $period  = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
        $rows    = $this->collection->between($user, $campusId, ...$period);
        $columns = FeeCollection::columns($user, $rows);
        $days    = $rows->groupBy('day');
        // Expenses are only for those who may see the school's finances.
        $seesOut = $user->can('finance.view');
        $spent   = $seesOut ? $this->report->spentByDay($user, $campusId, ...$period) : collect();

        $line = function (Collection $rows, float $out) use ($columns, $seesOut) {
            $totals = FeeCollection::totals($rows, $columns);
            $in     = round(array_sum($totals), 2);

            return [$rows->unique(fn (array $row) => $row['payment']->group_id ?? $row['payment']->id)->count(), ...array_values($totals), $in,
                ...($seesOut ? [$out, round($in - $out, 2)] : [])];
        };
        $lines = $days->keys()->concat($spent->keys())->unique()->sort()->values()->map(fn (string $day) => [
            [Carbon::parse($day)->format('D, d M'), route('admin.fees.day-book', array_filter(['date' => $day, 'campus_id' => $campusId]))],
            ...$line($days->get($day, collect()), $spent->get($day, 0.0)),
        ])->all();

        return [
            'total'    => round($rows->sum(fn (array $row) => (float) $row['payment']->amount), 2),
            'methods'  => $rows->pluck('payment')->groupBy('method_label')->map(fn ($payments) => round($payments->sum(fn ($payment) => (float) $payment->amount), 2)),
            'receipts' => $line($rows, 0)[0],
            'table'    => new FigureTable(['Day', 'Receipts', ...$columns, 'Collected', ...($seesOut ? ['Spent', 'Left over'] : [])], $lines,
                [['Total', ...$line($rows, round($spent->sum(), 2))]]),
        ];
    }
}
