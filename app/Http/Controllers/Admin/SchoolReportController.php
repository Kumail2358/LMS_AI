<?php

namespace App\Http\Controllers\Admin;

use App\Ai\AiUnavailable;
use App\Ai\Assistant;
use App\Http\Controllers\Controller;
use App\Services\SchoolReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SchoolReportController extends Controller
{
    public function show(Request $request, SchoolReport $report, Assistant $assistant)
    {
        [$month, $campusId] = $this->choice($request);

        return view('reports.show', [
            'month'     => $month,
            'campuses'  => $this->campuses(),
            'campusId'  => $campusId ?? Auth::user()->campus_id,
            'figures'   => $report->figures(Auth::user(), $month, $campusId),
            'written'   => $report->written(Auth::user(), $month, $campusId),
            'assistant' => $assistant,
        ]);
    }

    public function write(Request $request, SchoolReport $report)
    {
        [$month, $campusId] = $this->choice($request);
        $page = redirect()->route('admin.reports', array_filter(['month' => $month->format('Y-m'), 'campus_id' => $campusId]));
        set_time_limit(120);

        try {
            $report->write(Auth::user(), $month, $campusId);
        } catch (AiUnavailable $problem) {
            return $page->with('error', $problem->getMessage());
        }

        return $page->with('success', 'The summary is ready.');
    }

    /** @return array{0: Carbon, 1: ?int} */
    private function choice(Request $request): array
    {
        $data = $request->validate([
            'month'     => ['nullable', 'date_format:Y-m', 'before_or_equal:' . today()->format('Y-m')],
            'campus_id' => ['nullable', Rule::in($this->campuses()->modelKeys())],
        ]);

        return [Carbon::createFromFormat('!Y-m', $data['month'] ?? today()->format('Y-m')), isset($data['campus_id']) ? (int) $data['campus_id'] : null];
    }
}
