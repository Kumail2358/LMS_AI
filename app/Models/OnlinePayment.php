<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One payment as 1BILL reported it. */
class OnlinePayment extends Model
{
    public const STATUSES = ['matched' => 'Matched', 'review' => 'Needs a look', 'handled' => 'Handled', 'test' => 'Test'];

    protected $fillable = ['institution_id', 'reference', 'bank_reference', 'paid_at', 'amount', 'bank', 'status', 'problem', 'invoice_id', 'payment_id',
        'note', 'handled_by', 'handled_at'];
    protected $casts = ['paid_at' => 'datetime', 'handled_at' => 'datetime', 'amount' => 'float'];

    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function payment() { return $this->belongsTo(Payment::class); }
    public function handler() { return $this->belongsTo(User::class, 'handled_by'); }
}
