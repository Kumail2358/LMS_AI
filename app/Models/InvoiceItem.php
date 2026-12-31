<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a monthly challan. The name is copied, so renaming a fee type leaves old challans alone. */
class InvoiceItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['invoice_id', 'fee_type_id', 'name', 'amount'];
    protected $casts    = ['amount' => 'decimal:2'];

    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function feeType() { return $this->belongsTo(FeeType::class); }
}
