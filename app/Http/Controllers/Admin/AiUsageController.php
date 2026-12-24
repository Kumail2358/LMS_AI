<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiRequest;
use Illuminate\Support\Facades\Auth;

class AiUsageController extends Controller
{
    public function __invoke()
    {
        $school = Auth::user()->institution;

        return view('reports.ai-usage', [
            'limit'    => $school->aiLimit(),
            'used'     => $school->aiUsed(),
            'requests' => AiRequest::where('institution_id', $school->id)->with('user')->latest()->latest('id')->paginate(30),
        ]);
    }
}
