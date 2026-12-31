<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OfflineCounter;
use App\Models\OfflinePayment;
use App\Services\OfflineFees;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The computers that take fees offline, and the payments they sent. */
class OfflinePaymentController extends Controller
{
    public function index(Request $request)
    {
        $show = $request->query('show') === 'look' ? 'look' : 'all';

        return view('fees.offline-payments', [
            'show'     => $show,
            'counters' => OfflineCounter::forStaff(Auth::user())->active()->with(['campus', 'chooser'])->orderBy('campus_id')->get(),
            'waiting'  => $this->payments()->needsLook()->count(),
            'payments' => $this->payments()->when($show === 'look', fn ($q) => $q->needsLook())
                ->with(['counter.campus', 'student.user', 'taker', 'handler'])->latest('taken_on')->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function apply(OfflinePayment $offlinePayment, OfflineFees $fees)
    {
        $this->ensureCounterInScope($offlinePayment->counter);
        $fees->apply($offlinePayment, Auth::user());

        return back()->with('success', "Payment {$offlinePayment->receipt_number} is now on the student's oldest unpaid vouchers.");
    }

    public function handle(Request $request, OfflinePayment $offlinePayment)
    {
        $this->ensureCounterInScope($offlinePayment->counter);
        $data = $request->validate(['note' => 'required|string|max:255'], ['note.required' => 'Say what was done.']);

        // Money that is on no voucher becomes "handled". Money that is on one stays recorded.
        $by   = ['handled_by' => Auth::id(), 'handled_at' => now()] + $data;
        $done = $offlinePayment->newQuery()->whereKey($offlinePayment->id)->where('status', 'review')->update($by + ['status' => 'handled'])
            ?: $offlinePayment->newQuery()->whereKey($offlinePayment->id)->where('status', 'recorded')->needsLook()->update($by);

        return back()->with($done ? 'success' : 'error', $done ? 'Marked as handled.' : 'This payment was already handled.');
    }

    public function stop(OfflineCounter $counter)
    {
        $this->ensureCounterInScope($counter);
        $counter->update(['stopped_at' => now()]);

        return back()->with('success', "{$counter->name} stops taking fees offline the next time it has internet. Payments it still holds are accepted.");
    }

    private function payments()
    {
        return OfflinePayment::whereHas('counter', fn ($q) => $q->forStaff(Auth::user()));
    }

    private function ensureCounterInScope(OfflineCounter $counter): void
    {
        abort_unless($counter->isInScopeOf(Auth::user()), 403);
    }
}
