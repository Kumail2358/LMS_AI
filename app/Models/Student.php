<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Support\FeeShares;
use Illuminate\Support\Collection;

class Student extends Model
{
    use BelongsToCampus, HasFactory;

    protected $fillable = [
        'user_id','institution_id','campus_id','grade_level_id','student_id',
        'admission_date','status','b_form_number','fee_discount_percent','tuition_discount_percent','blood_group','medical_notes',
    ];
    protected $casts = ['admission_date' => 'date'];

    public function user()         { return $this->belongsTo(User::class); }
    public function institution()  { return $this->belongsTo(Institution::class); }
    public function gradeLevel()   { return $this->belongsTo(GradeLevel::class); }
    public function enrollments()  { return $this->hasMany(Enrollment::class); }
    public function grades()       { return $this->hasMany(Grade::class); }
    public function submissions()  { return $this->hasMany(Submission::class); }
    public function dailyAttendance() { return $this->hasMany(DailyAttendance::class); }
    public function attendance()   { return $this->hasMany(Attendance::class); }
    public function invoices()     { return $this->hasMany(Invoice::class); }
    public function guardians()    { return $this->belongsToMany(ParentGuardian::class, 'guardian_student', 'student_id', 'guardian_id')->withPivot('is_primary'); }
    public function records()      { return $this->hasMany(StudentRecord::class); }
    public function disciplinaryRecords(){ return $this->hasMany(DisciplinaryRecord::class); }
    public function extracurriculars(){ return $this->hasMany(ExtracurricularActivity::class); }

    /** By name, admission number, a parent's name or phone, or the number of a paper receipt. */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(fn ($q) => $q
            ->where('student_id', 'like', "%{$search}%")
            ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orWhereHas('guardians.user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
            ->when(ctype_digit($search), fn ($q) => $q->orWhereHas('invoices.payments.bookReceipt', fn ($q) => $q->where('number', $search))));
    }

    public function scholarships()
    {
        return $this->belongsToMany(Scholarship::class, 'student_scholarships')->using(StudentScholarship::class)
            ->withPivot('awarded_date', 'expiry_date')->withTimestamps()->with('feeTypes');
    }

    /** Optional fees this student pays, such as transport. */
    public function optionalFees() { return $this->belongsToMany(FeeType::class); }

    public function courses()
    {
        return $this->belongsToMany(Course::class, 'enrollments')->withPivot('status','enrolled_at')
            ->wherePivot('status', '!=', 'dropped');
    }

    /** Homework in all of the student's courses, each with "mySubmission". */
    public function homework(): Collection
    {
        return Assignment::whereIn('course_id', $this->courses()->pluck('courses.id'))
            ->with(['course.subject', 'course.semester', 'submissions' => fn ($q) => $q->where('student_id', $this->id)])
            ->orderBy('due_date')
            ->get()
            ->each(fn (Assignment $assignment) => $assignment->setRelation('mySubmission', $assignment->submissions->first()));
    }

    /** Other children of the same parents, at the same school. */
    public function siblings()
    {
        return self::where('institution_id', $this->institution_id)
            ->whereKeyNot($this->id)
            ->whereHas('guardians', fn ($q) => $q->whereIn('parents_guardians.id', $this->guardians()->select('parents_guardians.id')));
    }

    /**
     * What comes off a month's bill: the student's tuition discount and own discount, then each scholarship.
     * The tuition discount is of the tuition alone, a scholarship is of the fees it was set to, and the
     * student's own discount is of every fee. Percentages are of the full price. Nothing takes more than is
     * left of the fees it is for, so a tuition scholarship never pays for transport.
     *
     * @param array<int, array{id: ?int, tuition: bool, amount: mixed}> $fees what is on the bill
     * @param array<int, float> $taken what other bills of the month already took off, by scholarship: a fixed amount counts once a month
     * @param float $typed a discount the office typed on the bill itself
     * @return array<int, array{name: string, amount: float}>
     */
    public function discountsOn(array $fees, CarbonInterface $month, array $taken = [], float $typed = 0): array
    {
        $lines  = [];
        $shares = new FeeShares($fees);
        $take   = function (string $name, float $discount, array $more = []) use (&$lines, $shares) {
            $off = $shares->take($discount, $more);
            if ($off > 0) {
                $lines[] = ['name' => $name, 'amount' => $off] + $more;
            }
        };

        $take('Discount', $typed, ['typed' => true]);
        $take($this->tuition_discount_label, round($shares->total(['tuition' => true]) * $this->tuition_discount_percent / 100, 2), ['tuition' => true]);
        $take('Discount', round($shares->total() * $this->fee_discount_percent / 100, 2));
        // Those for certain fees go first. One for the whole bill can still use what they leave.
        foreach ($this->scholarships->sortBy(fn (Scholarship $scholarship) => [$scholarship->feeTypes->isEmpty(), $scholarship->id]) as $scholarship) {
            if ($scholarship->is_active && $scholarship->pivot->covers($month)) {
                $for = $scholarship->feeTypes->isEmpty() ? [] : ['fees' => $scholarship->feeTypes->modelKeys()];
                $off = $scholarship->discountOn($shares->total($for));
                if ($scholarship->kind === 'amount') {
                    $off = max(0, round($off - ($taken[$scholarship->id] ?? 0), 2));
                }
                $take($scholarship->name, $off, ['scholarship_id' => $scholarship->id] + $for);
            }
        }

        return $lines;
    }

    /** "Half fee" for 50%, as the office calls it. Empty for a student who pays the full tuition. */
    public function getTuitionDiscountLabelAttribute(): string
    {
        return match ((float) $this->tuition_discount_percent) {
            0.0     => '',
            50.0    => 'Half fee',
            100.0   => 'Free tuition',
            default => 'Tuition ' . (float) $this->tuition_discount_percent . '% off',
        };
    }

    public function getNameAttribute(): string { return $this->user->name ?? ''; }
    public function getEmailAttribute(): string{ return $this->user->email ?? ''; }
}
