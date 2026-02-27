<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_id','payment_method_id','processed_by','transaction_id',
        'amount','currency','status','gateway','gateway_response','paid_at','receipt',
    ];
    protected $casts = ['paid_at' => 'datetime', 'gateway_response' => 'array', 'amount' => 'decimal:2'];

    public function invoice()       { return $this->belongsTo(Invoice::class); }
    public function paymentMethod() { return $this->belongsTo(PaymentMethod::class); }
    public function processedBy()   { return $this->belongsTo(User::class, 'processed_by'); }
}
