<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one class pays for one fee type at one campus. */
class ClassFee extends Model
{
    protected $fillable = ['campus_id', 'grade_level_id', 'fee_type_id', 'amount'];
    protected $casts    = ['amount' => 'decimal:2'];

    public function feeType() { return $this->belongsTo(FeeType::class); }
}
