<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One payment as a computer without internet took it. */
class OfflinePayment extends Model
{
    public const STATUSES = ['recorded' => 'Recorded', 'review' => 'Needs a look', 'handled' => 'Handled', 'cancelled' => 'Cancelled'];

    protected $fillable = ['uuid', 'institution_id', 'offline_counter_id', 'number', 'student_id', 'taken_by', 'taken_on', 'amount', 'method',
        'details', 'status', 'problem', 'group_id', 'note', 'handled_by', 'handled_at'];
    protected $casts = ['taken_on' => 'date', 'handled_at' => 'datetime', 'amount' => 'float', 'details' => 'array'];

    public function counter() { return $this->belongsTo(OfflineCounter::class, 'offline_counter_id'); }
    public function student() { return $this->belongsTo(Student::class); }
    public function taker()   { return $this->belongsTo(User::class, 'taken_by'); }
    public function handler() { return $this->belongsTo(User::class, 'handled_by'); }

    /** Not on any voucher yet, or on one with something to put right, such as its book number. */
    public function scopeNeedsLook(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('status', 'review')
            ->orWhere(fn ($q) => $q->where('status', 'recorded')->whereNotNull('problem')->whereNull('handled_at')));
    }

    public function getNeedsLookAttribute(): bool
    {
        return $this->status === 'review' || ($this->status === 'recorded' && $this->problem && !$this->handled_at);
    }

    public function getReceiptNumberAttribute(): string
    {
        return $this->counter->receiptNumber($this->number);
    }
}
