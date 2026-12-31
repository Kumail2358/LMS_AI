<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Services\OfficeSheetImport;
use App\Services\OfficeSheets;
use App\Support\FigureTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Brings the office's two Excel workbooks in: upload, check, then confirm. Nothing is saved before the last step. */
class OfficeSheetImportController extends Controller
{
    /** How long a checked upload waits for its confirmation. */
    private const HOURS = 2;

    public function create()
    {
        return view('admin.office-import', ['campuses' => $this->campuses()]);
    }

    public function check(Request $request, OfficeSheets $sheets)
    {
        $file = ['file', 'max:10240', 'extensions:xlsx'];
        $data = $request->validate([
            'campus_id'    => ['required', Rule::in($this->campuses()->modelKeys())],
            'school_sheet' => ['required', ...$file],
            'collection'   => ['required', ...$file],
            'details'      => ['nullable', ...$file],
        ], ['extensions' => 'Choose an .xlsx file.', 'uploaded' => 'The file did not arrive. It may be larger than the server allows.']);

        // The workbooks need more than PHP's usual 128 MB. A host that does not allow the change ignores it.
        if (in_array(ini_get('memory_limit'), ['128M', '256M'], true)) {
            @ini_set('memory_limit', '512M');
        }
        @set_time_limit(180);

        $plan = $sheets->read($request->file('school_sheet')->getRealPath(), $request->file('collection')->getRealPath(), $request->file('details')?->getRealPath());
        $this->keep($plan + ['campus_id' => (int) $data['campus_id'], 'token' => Str::random(20)]);

        return redirect()->route('admin.students.workbooks.preview');
    }

    public function preview(OfficeSheetImport $import)
    {
        $plan = $this->kept();
        if (!$plan) {
            return redirect()->route('admin.students.workbooks')->with('error', 'Upload the workbooks first. A checked upload is kept for ' . self::HOURS . ' hours.');
        }
        $campus = $this->campuses()->findOrFail($plan['campus_id']);

        return view('admin.office-import-preview', ['plan' => $plan, 'campus' => $campus, 'check' => $import->check($plan, $campus), 'table' => $this->classes($plan)]);
    }

    public function store(Request $request, OfficeSheetImport $import)
    {
        $plan = $this->kept();
        // The token is from the page that was read, so an upload made since in another tab is not confirmed by mistake.
        if (!$plan || $request->input('token') !== $plan['token']) {
            return redirect()->route('admin.students.workbooks')->with('error', 'This check is no longer current. Upload the workbooks again.');
        }

        @set_time_limit(180);
        $totals = $import->run($plan, $this->campuses()->findOrFail($plan['campus_id']));
        Cache::forget($this->key());

        return redirect()->route('admin.students')->with('success', number_format($totals['students']) . ' students and ' . number_format($totals['receipts'])
            . ' receipts imported. The totals were counted again and agree with the workbooks.');
    }

    public function destroy()
    {
        Cache::forget($this->key());

        return redirect()->route('admin.students.workbooks')->with('success', 'The upload was removed. Nothing was imported.');
    }

    // ── The checked upload ─────────────────────────────────────────────────────

    private function key(): string
    {
        return 'office-import:' . Auth::id();
    }

    /** Encrypted, because it holds the names, phones and fees of every student. */
    private function keep(array $plan): void
    {
        Cache::put($this->key(), Crypt::encryptString(base64_encode(gzcompress(json_encode($plan, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)))), now()->addHours(self::HOURS));
    }

    private function kept(): ?array
    {
        $plan = Cache::get($this->key());

        return $plan ? json_decode(gzuncompress(base64_decode(Crypt::decryptString($plan))), true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /** One line for each class sheet. */
    private function classes(array $plan): FigureTable
    {
        $billed = OfficeSheets::billed($plan['year'], $plan['months']);
        $rows   = collect($plan['students'])->where('active', true)->groupBy('sheet')->map(fn ($class, string $sheet) => [
            $sheet,
            $class->count(),
            array_sum($plan['fees'][$class->first()['grade']] ?? []),
            $class->filter(fn (array $student) => $student['tuition_off'] > 0 || $student['all_off'] > 0)->count(),
            (float) $class->sum('fee'),
            (float) $class->sum(fn (array $student) => count(array_diff($billed, array_keys($student['months']))) * $student['fee']),
        ])->values();
        $sum = fn (int $column) => $rows->sum(fn (array $row) => $row[$column]);

        return new FigureTable(['Class sheet', 'Students', 'Full fee', 'On half fee or free', 'Fees a month', 'Owed'], $rows->all(),
            [['All', $sum(1), null, $sum(3), $sum(4), $sum(5)]]);
    }
}
