<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** A scholarship given to a student, from one month until another, or with no end. */
class StudentScholarship extends Pivot
{
    protected $table = 'student_scholarships';

    protected $casts = ['awarded_date' => 'date', 'expiry_date' => 'date'];

    public function covers(CarbonInterface $month): bool
    {
        return $this->awarded_date->lte($month->copy()->endOfMonth())
            && ($this->expiry_date === null || $this->expiry_date->gte($month->copy()->startOfMonth()));
    }

    /** "From Jan 2027 until Jun 2027" */
    public function getPeriodAttribute(): string
    {
        return "From {$this->awarded_date->format('M Y')}" . ($this->expiry_date ? " until {$this->expiry_date->format('M Y')}" : ', no end');
    }
}
