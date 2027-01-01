<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Admission extends Model
{
    use BelongsToCampus, HasFactory;

    protected $fillable = [
        'institution_id','campus_id','application_number','full_name','email','phone',
        'date_of_birth','gender','nationality','address',
        'grade_level_id','academic_year_id','previous_school','previous_gpa',
        'guardian_name','guardian_phone','guardian_email','guardian_relation',
        'status','entered_by','current_step','remarks','reviewed_by','reviewed_at',
    ];
    protected $casts = ['date_of_birth' => 'date', 'reviewed_at' => 'datetime'];

    public function institution()  { return $this->belongsTo(Institution::class); }
    public function gradeLevel()   { return $this->belongsTo(GradeLevel::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function reviewedBy()   { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function enteredBy()    { return $this->belongsTo(User::class, 'entered_by'); }
    public function documents()    { return $this->hasMany(AdmissionDocument::class); }

    protected static function booted()
    {
        static::creating(function (Admission $admission) {
            if (empty($admission->application_number)) {
                do {
                    $number = 'APP-' . date('Y') . '-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                } while (static::where('application_number', $number)->exists());

                $admission->application_number = $number;
            }
        });
    }
}
