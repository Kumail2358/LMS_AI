<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one course did on one day, and what is left to do at home. */
class DiaryEntry extends Model
{
    protected $fillable = ['course_id', 'date', 'classwork', 'homework', 'written_by'];
    protected $casts    = ['date' => 'date'];

    public function course() { return $this->belongsTo(Course::class); }
    public function writer() { return $this->belongsTo(User::class, 'written_by'); }
}
