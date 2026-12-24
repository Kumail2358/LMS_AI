<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\StudentImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StudentImportController extends Controller
{
    public function create()
    {
        return view('admin.student-import', ['campuses' => $this->campuses()]);
    }

    public function template()
    {
        return response()->streamDownload(fn () => (new Xlsx(StudentImport::template()))->save('php://output'), 'students.xlsx');
    }

    public function store(Request $request, StudentImport $import)
    {
        $data = $request->validate([
            'campus_id' => ['required', Rule::in($this->campuses()->modelKeys())],
            'file'      => 'required|file|max:5120|extensions:xlsx,csv',
        ], [
            'file.extensions' => 'Choose an .xlsx or .csv file.',
        ]);

        $file   = $request->file('file');
        $result = $import->run($file->getRealPath(), strtolower($file->getClientOriginalExtension()), Auth::user()->institution_id, (int) $data['campus_id']);

        if ($result['errors']) {
            return back()->withInput()->with('import_errors', array_slice($result['errors'], 0, 50))->with('import_error_count', count($result['errors']));
        }

        return redirect()->route('admin.students')->with('success', "{$result['created']} student(s) imported. Add them to a class section next.");
    }
}
