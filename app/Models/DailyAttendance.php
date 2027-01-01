<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One student's place in the class register for one day. */
class DailyAttendance extends Model
{
    /** In the order the button on the register goes through them. */
    public const STATUSES = ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'On leave'];

    /** One status and note for each student, by student id. */
    public const RULES = [
        'status'    => 'required|array',
        'status.*'  => 'in:present,absent,late,excused',
        'remarks'   => 'nullable|array',
        'remarks.*' => 'nullable|string|max:255',
    ];

    protected $table    = 'daily_attendance';
    protected $fillable = ['student_id', 'class_section_id', 'date', 'status', 'remarks', 'recorded_by', 'alerted_at'];
    protected $casts    = ['date' => 'date', 'alerted_at' => 'datetime'];

    public function student()      { return $this->belongsTo(Student::class); }
    public function classSection() { return $this->belongsTo(ClassSection::class); }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status];
    }

    /** Share of days at school. Coming late still counts as coming. */
    public static function rate(iterable $statuses): ?int
    {
        $statuses = collect($statuses);

        return $statuses->isEmpty() ? null : (int) round($statuses->filter(fn ($status) => in_array($status, ['present', 'late'], true))->count() / $statuses->count() * 100);
    }
}
