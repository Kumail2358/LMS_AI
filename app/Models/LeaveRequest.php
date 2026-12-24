<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class LeaveRequest extends Model
{
    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    protected $fillable = ['user_id', 'leave_type_id', 'from_date', 'to_date', 'is_half_day', 'days', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];
    protected $casts    = ['from_date' => 'date', 'to_date' => 'date', 'is_half_day' => 'boolean', 'days' => 'float', 'decided_at' => 'datetime'];

    public function user()    { return $this->belongsTo(User::class); }
    public function type()    { return $this->belongsTo(LeaveType::class, 'leave_type_id'); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }

    /** Touching any day between two dates. */
    public function scopeBetween(Builder $query, Carbon $from, Carbon $to): void
    {
        $query->whereDate('from_date', '<=', $to)->whereDate('to_date', '>=', $from);
    }

    /** Dates in words, such as "24 Dec 2026" or "24 Dec 2026 to 26 Dec 2026". */
    public function getPeriodAttribute(): string
    {
        $from = $this->from_date->format('d M Y');

        return match (true) {
            $this->is_half_day                        => "{$from} (half day)",
            $this->from_date->equalTo($this->to_date) => $from,
            default                                   => "{$from} to {$this->to_date->format('d M Y')}",
        };
    }

    /** Staff may take back a request until the leave begins. */
    public function canBeWithdrawn(): bool
    {
        return $this->status === 'pending' || ($this->status === 'approved' && $this->from_date->isFuture());
    }
}
