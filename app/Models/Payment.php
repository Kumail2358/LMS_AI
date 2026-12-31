<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Payment extends Model
{
    use HasFactory;

    /** Ways the school office can receive money, stored in the "gateway" column. */
    public const OFFICE_METHODS = [
        'cash'          => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'cheque'        => 'Cheque',
        'mobile_wallet' => 'Mobile wallet',
    ];

    /** Every payment on the same receipt: this one, and those of the other bills that were paid with it. */
    public function onReceipt(): Collection
    {
        return $this->group_id
            ? self::where('group_id', $this->group_id)->where('status', 'success')->orderBy('id')->get()
            : new Collection([$this]);
    }

    public function getReceiptNumberAttribute(): string
    {
        return self::numberFor($this->id);
    }

    /** The number the office knows the receipt by: the one from its paper book, or ours when it has none. */
    public function getReceiptLabelAttribute(): string
    {
        return (string) ($this->bookReceipt->number ?? $this->receipt_number);
    }

    public static function numberFor(int $id): string
    {
        return 'RCT-' . str_pad($id, 6, '0', STR_PAD_LEFT);
    }

    public function getMethodLabelAttribute(): string
    {
        return $this->gateway === '1bill' ? '1BILL' : self::OFFICE_METHODS[$this->gateway] ?? ucfirst($this->gateway ?? 'Payment');
    }

    protected $fillable = [
        'invoice_id','group_id','book_receipt_id','payment_method_id','processed_by','transaction_id',
        'amount','currency','status','gateway','gateway_response','paid_at','receipt',
    ];
    protected $casts = ['paid_at' => 'datetime', 'gateway_response' => 'array', 'amount' => 'decimal:2'];

    public function invoice()       { return $this->belongsTo(Invoice::class); }
    public function bookReceipt()   { return $this->belongsTo(BookReceipt::class); }
    public function paymentMethod() { return $this->belongsTo(PaymentMethod::class); }
    public function processedBy()   { return $this->belongsTo(User::class, 'processed_by'); }
}
