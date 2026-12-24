<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FinanceReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class FinanceReportController extends Controller
{
    public function __invoke(Request $request, FinanceReport $report)
    {
        $campuses = $this->campuses();
        $data     = $request->validate([
            'month'     => 'nullable|date_format:Y-m',
            'campus_id' => ['nullable', Rule::in($campuses->modelKeys())],
        ]);
        $month    = Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m'));
        $campusId = isset($data['campus_id']) ? (int) $data['campus_id'] : null;

        return view('expenses.report', [
            'month'    => $month,
            'campuses' => $campuses,
            'campusId' => $campusId ?? Auth::user()->campus_id,
            'report'   => $report->month(Auth::user(), $month, $campusId),
            'year'     => $report->year(Auth::user(), $month, $campusId),
        ]);
    }
}
