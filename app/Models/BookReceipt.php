<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A receipt written in the office's paper book. */
class BookReceipt extends Model
{
    /** What the office may type as a number. */
    public const RULES = ['nullable', 'integer', 'min:1', 'max:999999999'];

    protected $fillable = ['campus_id', 'number'];
    protected $casts    = ['number' => 'integer'];

    public function campus()   { return $this->belongsTo(Campus::class); }
    public function payments() { return $this->hasMany(Payment::class); }
}
