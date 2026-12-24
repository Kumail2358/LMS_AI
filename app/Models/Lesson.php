<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A course taught in one period of one weekday, every week of its semester. */
class Lesson extends Model
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    protected $fillable = ['course_id', 'period_id', 'day', 'room'];
    protected $casts    = ['day' => 'integer'];

    public function course() { return $this->belongsTo(Course::class); }
    public function period() { return $this->belongsTo(Period::class); }

    /** Lessons of the current semester, with what a timetable shows. */
    public function scopeCurrent($query)
    {
        return $query->whereHas('course.semester', fn ($q) => $q->where('is_current', true))
            ->with(['period', 'course.subject', 'course.teacher.user', 'course.classSection.gradeLevel'])->get();
    }

    /** The lesson's own room, or the course's usual one. */
    public function getPlaceAttribute(): ?string
    {
        return $this->room ?: $this->course->room;
    }
}
