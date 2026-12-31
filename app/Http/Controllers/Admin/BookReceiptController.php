<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookReceipt;
use App\Models\Payment;
use App\Services\ReceiptBook;
use Illuminate\Http\Request;

class BookReceiptController extends Controller
{
    /** Correct the paper receipt number of a payment, and of the others on the same receipt. */
    public function __invoke(Request $request, Payment $payment, ReceiptBook $book)
    {
        $this->ensureInScope($payment->invoice);
        // Only money taken at the office has a paper receipt.
        abort_unless($payment->status === 'success' && isset(Payment::OFFICE_METHODS[$payment->gateway]), 404);

        $data   = $request->validate(['book_number' => BookReceipt::RULES]);
        $number = isset($data['book_number']) ? (int) $data['book_number'] : null;
        $book->assign($payment->onReceipt(), $payment->bookReceipt->campus_id ?? $payment->invoice->campus_id, $number, 'book_number');

        return back()->with('success', $number ? "Book receipt number changed to {$number}." : 'Book receipt number removed.');
    }
}
