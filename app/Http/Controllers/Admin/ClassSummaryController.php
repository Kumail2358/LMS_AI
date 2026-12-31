<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\ClassFeeSheet;
use App\Services\ClassSummary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ClassSummaryController extends Controller
{
    public function __construct(private ClassSummary $summary) {}

    public function index(Request $request)
    {
        return view('fees.class-summary', $this->data($request));
    }

    public function download(Request $request)
    {
        return $this->data($request)['table']->download('Class Summary, ' . today()->format('d M Y'));
    }

    private function data(Request $request): array
    {
        $campuses = $this->campuses();
        $data     = $request->validate(['campus_id' => ['nullable', Rule::in($campuses->modelKeys())]]);
        $campusId = isset($data['campus_id']) ? (int) $data['campus_id'] : null;
        $year     = AcademicYear::where('institution_id', Auth::user()->institution_id)->where('is_current', true)->first();

        return ['campuses' => $campuses, 'campusId' => $campusId, 'starts' => ClassFeeSheet::months($year)->first(),
            'table' => $this->summary->table(Auth::user(), $campusId, $year)];
    }
}
