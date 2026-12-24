<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a course means to teach in one week. */
class WeeklyPlan extends Model
{
    protected $fillable = ['course_id', 'week', 'notes'];
    protected $casts    = ['week' => 'date'];

    public function course() { return $this->belongsTo(Course::class); }
    public function topics() { return $this->belongsToMany(SyllabusTopic::class)->orderBy('position'); }
}
