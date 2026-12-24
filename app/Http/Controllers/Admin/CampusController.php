<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CampusController extends Controller
{
    public function index()
    {
        return view('admin.campuses', [
            'campuses' => Campus::where('institution_id', Auth::user()->institution_id)
                ->withCount(['students', 'staff'])
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        Campus::create($this->validated($request) + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Campus added.');
    }

    public function update(Request $request, Campus $campus)
    {
        $this->ensureSameInstitution($campus->institution_id);
        $campus->update($this->validated($request, $campus));

        return back()->with('success', 'Campus updated.');
    }

    private function validated(Request $request, ?Campus $campus = null): array
    {
        return $request->validate([
            'name'    => ['required', 'string', 'max:100', Rule::unique('campuses')->where('institution_id', Auth::user()->institution_id)->ignore($campus)],
            'address' => 'nullable|string|max:255',
            'phone'   => 'nullable|string|max:20',
        ]);
    }
}
