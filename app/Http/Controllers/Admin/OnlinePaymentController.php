<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlinePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** What 1BILL reported, and the school's connection to it. A payment may match no campus, so this is for the whole school. */
class OnlinePaymentController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Auth::user()->campus_id, 403);
        $request->validate(['status' => ['nullable', Rule::in(array_keys(OnlinePayment::STATUSES))]]);

        return view('fees.online-payments', [
            'school'   => Auth::user()->institution,
            'waiting'  => OnlinePayment::where('institution_id', Auth::user()->institution_id)->where('status', 'review')->count(),
            'payments' => OnlinePayment::where('institution_id', Auth::user()->institution_id)
                ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
                ->with(['invoice.student.user', 'handler'])->latest('paid_at')->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function handle(Request $request, OnlinePayment $onlinePayment)
    {
        abort_if(Auth::user()->campus_id, 403);
        $this->ensureSameInstitution($onlinePayment->institution_id);
        $data = $request->validateWithBag("payment{$onlinePayment->id}", ['note' => 'required|string|max:255'], ['note.required' => 'Say what was done with the money.']);

        $done = OnlinePayment::whereKey($onlinePayment->id)->where('status', 'review')
            ->update(['status' => 'handled', 'handled_by' => Auth::id(), 'handled_at' => now()] + $data);

        return back()->with($done ? 'success' : 'error', $done ? 'Marked as handled.' : 'This payment was already handled.');
    }

    /** Whoever knows the secret can report payments, so this needs settings.manage. */
    public function updateSettings(Request $request)
    {
        abort_if(Auth::user()->campus_id, 403);
        $school = Auth::user()->institution;
        $data   = $request->validate([
            'onebill_prefix' => 'nullable|digits:10',
            'onebill_secret' => ['nullable', 'string', 'min:16', 'max:255', Rule::requiredIf(fn () => $request->filled('onebill_prefix') && !$school->onebill_secret)],
        ], ['onebill_prefix.digits' => 'Enter the 10 digits that come before the challan number: 6 for the network and 4 for your school.']);

        $school->onebill_prefix = $data['onebill_prefix'] ?? null;
        // Clearing the number turns 1BILL off and forgets the secret. An empty secret otherwise keeps the old one.
        $school->onebill_secret = $school->onebill_prefix ? ($data['onebill_secret'] ?? $school->onebill_secret) : null;
        $school->save();

        return back()->with('success', $school->takesOneBill() ? '1BILL is on. New prints of challans show the 1BILL number.' : '1BILL is off.');
    }
}
