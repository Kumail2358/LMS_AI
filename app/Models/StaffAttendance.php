<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One member of staff on one day. Leave is not stored here: it comes from approved leave requests. */
class StaffAttendance extends Model
{
    public const STATUSES = ['present' => 'Present', 'late' => 'Late', 'half_day' => 'Half day', 'absent' => 'Absent'];

    protected $table    = 'staff_attendance';
    protected $fillable = ['user_id', 'date', 'status', 'arrived_at', 'left_at', 'remarks', 'recorded_by'];
    protected $casts    = ['date' => 'date'];

    public function user() { return $this->belongsTo(User::class); }
}
