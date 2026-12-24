<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Invoice;
use App\Services\OneBill;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 1BILL, reached through a payment partner. The messages follow EZBILL's published format
 * (https://ezbill.pk/blog/1bill-api-integration-pakistan/). Amounts are whole paisa.
 * Another partner needs its own version of this file only.
 */
class OneBillController extends Controller
{
    private const FOUND = '00', NOT_FOUND = '01', BLOCKED = '02';

    public function __construct(private readonly OneBill $bills)
    {
    }

    /** A bank asks what a number owes, while the parent waits in the bank's app. */
    public function inquiry(Request $request, Institution $institution)
    {
        $this->checkSignature($request, $institution);
        $invoice = $this->bills->find($institution, (string) $request->input('consumer_number'));

        if (!$invoice) {
            return response()->json(['response_code' => self::NOT_FOUND]);
        }

        $payment = $invoice->payments()->where('status', 'success')->latest('paid_at')->latest('id')->first();
        $isPaid  = $invoice->status === 'paid' && $payment;
        if (!$isPaid && (!in_array($invoice->status, Invoice::UNPAID, true) || $invoice->amountDue() <= 0)) {
            return response()->json(['response_code' => self::BLOCKED]); // waived, or covered by a scholarship
        }

        // The late fine is already in it, and banks ask again each time, so both amounts are what is owed today.
        $amount = $this->paisa($isPaid ? $invoice->net_amount : $invoice->amountDue());

        return response()->json([
            'response_code'          => self::FOUND,
            'consumer_name'          => $this->shortName($invoice->student->name),
            'bill_status'            => $isPaid ? 'P' : 'U',
            'due_date'               => $invoice->due_date->toDateString(),
            'amount_within_due_date' => $amount,
            'amount_after_due_date'  => $amount,
            'billing_month'          => ($invoice->billing_month ?? $invoice->due_date)->format('Y-m'),
            'reserved'               => '',
        ] + ($isPaid ? [
            'date_paid'    => $payment->paid_at->toDateString(),
            'amount_paid'  => $this->paisa($invoice->amountPaid()),
            'tran_auth_id' => str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT),
        ] : []));
    }

    /** The parent has paid. Anything but a 2xx answer is sent again later. */
    public function payment(Request $request, Institution $institution)
    {
        $this->checkSignature($request, $institution);
        $data = $request->validate([
            'consumer_number' => 'required|string|max:20',
            'tran_auth_id'    => 'required|string|max:50',
            'amount_minor'    => 'required|integer|min:1',
            'tran_date'       => 'required|date_format:Ymd',
            'tran_time'       => 'required|date_format:His',
            'bank_mnemonic'   => 'nullable|string|max:20',
            'sandbox'         => 'nullable|boolean',
        ]);

        // The bank's own clock time, kept as it is, like the dates the office types in.
        $this->bills->record($institution, $data['consumer_number'], $data['tran_auth_id'], Carbon::createFromFormat('Ymd His', "{$data['tran_date']} {$data['tran_time']}"),
            $data['amount_minor'] / 100, $data['bank_mnemonic'] ?? null, (bool) ($data['sandbox'] ?? false));

        return response()->noContent(200);
    }

    private function checkSignature(Request $request, Institution $school): void
    {
        abort_unless($school->takesOneBill(), 404);

        $time     = (string) $request->header('X-EZBILL-Timestamp');
        $expected = 'v1=' . hash_hmac('sha256', $time . '.' . $request->getContent(), $school->onebill_secret);

        // An old message is refused, so a copied one cannot be sent again later.
        abort_unless(hash_equals($expected, (string) $request->header('X-EZBILL-Signature'))
            && ctype_digit($time) && abs(now()->timestamp - (int) $time) <= 300, 401);
    }

    /** "Hamza A.": enough for a parent to recognise, without telling a stranger the full name. */
    private function shortName(string $name): string
    {
        [$first, $last] = [Str::before($name, ' '), Str::contains($name, ' ') ? Str::afterLast($name, ' ') : ''];

        return Str::limit($first, 25, '') . ($last === '' ? '' : ' ' . Str::upper(Str::substr($last, 0, 1)) . '.');
    }

    private function paisa(float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
