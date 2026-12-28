<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;

class Institution extends Model
{
    use HasFactory;

    /** Each plan includes everything in the ones before it. */
    public const PLANS = ['basic' => 'Basic', 'standard' => 'Standard', 'premium' => 'Premium'];

    /** Features above Basic, with the first plan that includes them. Anything not listed is in every plan. */
    public const FEATURES = [
        'homework' => 'standard',
        'diary'    => 'standard',
        'teaching-plan' => 'standard',
        'quizzes'  => 'standard',
        'ai-reports' => 'standard',
        'ai-questions' => 'premium',
        'ai-lessons'   => 'premium',
    ];

    private const GRADING_SCALE = [
        ['grade' => 'A+', 'min' => 90], ['grade' => 'A', 'min' => 80], ['grade' => 'B', 'min' => 70],
        ['grade' => 'C', 'min' => 60], ['grade' => 'D', 'min' => 50], ['grade' => 'F', 'min' => 0],
    ];

    protected $attributes = ['plan' => 'basic', 'late_fine_type' => 'none', 'challan_due_days' => 10, 'staff_grace_minutes' => 0, 'payroll_days' => 30, 'payroll_lates_per_day' => 0];

    // The plan and the AI maximum are left out on purpose: a school must not be able to change its own.
    protected $fillable = [
        'name','code','logo','address','city','country',
        'phone','email','website','timezone','currency','is_active',
        'late_fine_type','late_fine_amount','late_fine_max','late_fine_grace_days','late_fine_from','challan_note','next_challans_on','challan_due_days','grading_scale','school_days','alert_channels',
        'staff_starts_at','staff_grace_minutes','payroll_days','payroll_lates_per_day','ai_rupees_per_student',
    ];

    protected $hidden = ['onebill_secret'];

    protected $casts = ['onebill_secret' => 'encrypted', 'is_active' => 'boolean', 'late_fine_from' => 'date', 'next_challans_on' => 'date', 'challan_due_days' => 'integer', 'grading_scale' => 'array', 'school_days' => 'array', 'alert_channels' => 'array', 'staff_grace_minutes' => 'integer', 'payroll_days' => 'integer', 'payroll_lates_per_day' => 'integer',
        'ai_rupees_per_student' => 'float', 'ai_max_rupees_per_student' => 'float'];

    public function hasFeature(string $feature): bool
    {
        $plans = array_keys(self::PLANS);

        return array_search($this->plan, $plans, true) >= array_search(self::FEATURES[$feature] ?? 'basic', $plans, true);
    }

    /** Parents can pay this school's challans in their bank or wallet app. */
    public function takesOneBill(): bool
    {
        return $this->onebill_prefix && $this->onebill_secret;
    }

    /** What the school may spend on AI in a month, in US dollars. A very small school still gets enough for a few reports. */
    public function aiLimit(): float
    {
        $rupees = $this->aiRupeesPerStudent();

        return $rupees > 0 ? max(1, $this->billableStudentCount() * $rupees / config('ai.rupees_per_dollar')) : 0;
    }

    /** The school's own choice, or the usual limit, but never above its maximum. */
    public function aiRupeesPerStudent(): float
    {
        return min($this->ai_rupees_per_student ?? config('ai.rupees_per_student'), $this->aiMaxRupeesPerStudent());
    }

    public function aiMaxRupeesPerStudent(): float
    {
        return $this->ai_max_rupees_per_student ?? config('ai.max_rupees_per_student');
    }

    /** What it has spent this month, with what is set aside for answers still being written. */
    public function aiUsed(): float
    {
        return (float) AiRequest::where('institution_id', $this->id)->where('created_at', '>=', today()->startOfMonth())->sum('cost');
    }

    /** The number a school is billed for. Alumni, withdrawn and suspended students do not count. */
    public function billableStudentCount(): int
    {
        return Student::where('institution_id', $this->id)->where('status', 'active')->count();
    }

    /** The late fine rule in words, for challans. Empty when there is none. */
    public function lateFineText(): ?string
    {
        if ($this->late_fine_type === 'none') {
            return null;
        }

        $grace = $this->late_fine_grace_days ? " more than {$this->late_fine_grace_days} day(s)" : '';

        return "Late fee if paid{$grace} after the due date: " . $this->formatMoney($this->late_fine_amount)
            . ($this->late_fine_type === 'per_day' ? ' per day' : '')
            . ($this->late_fine_type === 'per_day' && $this->late_fine_max ? ', up to ' . $this->formatMoney($this->late_fine_max) : '') . '.';
    }

    /** The school's grades from best to worst, each with the lowest percentage that earns it. */
    public function gradingScale(): array
    {
        return $this->grading_scale ?: self::GRADING_SCALE;
    }

    public function gradeFor(float $percent): string
    {
        return collect($this->gradingScale())->first(fn (array $row) => $percent >= $row['min'])['grade'];
    }

    /** @return array<int, string> weekday names by number, Monday to Saturday unless the school chose others */
    public function schoolDays(): array
    {
        return array_intersect_key(Lesson::DAYS, array_flip($this->school_days ?: [1, 2, 3, 4, 5, 6]));
    }

    /** @return string[] dates the school is open, without weekly days off and holidays from the calendar */
    public function workingDays(Carbon $from, Carbon $to): array
    {
        $holidays = Event::where('institution_id', $this->id)->where('is_holiday', true)->whereIn('audience', ['all', 'teachers'])
            ->whereDate('starts_at', '<=', $to)->whereDate('ends_at', '>=', $from)->get();
        $weekdays = $this->schoolDays();
        $days     = [];

        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $isHoliday = $holidays->contains(fn (Event $event) => $day->betweenIncluded($event->starts_at->copy()->startOfDay(), $event->ends_at));
            if (isset($weekdays[$day->dayOfWeekIso]) && !$isHoliday) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }

    /** Format an amount in this institution's currency, e.g. "Rs. 1,500.00". */
    public function formatMoney(float|string|null $amount): string
    {
        $prefix = $this->currency === 'PKR' ? 'Rs.' : $this->currency;

        return $prefix . ' ' . number_format((float) $amount, 2);
    }

    protected static function booted(): void
    {
        static::created(function (Institution $institution) {
            $institution->campuses()->create(['name' => 'Main Campus']);

            // Starting points. The school can change or delete them.
            $institution->roles()->create(['name' => 'Principal', 'permissions' => [
                'admissions.manage', 'academics.manage', 'students.view', 'students.manage', 'certificates.manage', 'attendance.manage', 'staff.manage', 'exams.manage', 'messages.manage', 'records.manage', 'fees.view', 'announcements.manage',
            ]]);
            $institution->roles()->create(['name' => 'Accountant', 'permissions' => ['fees.view', 'fees.manage', 'expenses.manage']]);

            $institution->leaveTypes()->create(['name' => 'Casual leave', 'days_per_year' => 10]);
            $institution->leaveTypes()->create(['name' => 'Sick leave', 'days_per_year' => 8]);
            $institution->leaveTypes()->create(['name' => 'Unpaid leave', 'is_paid' => false]);

            foreach (ExpenseCategory::DEFAULTS as $name) {
                $institution->expenseCategories()->create(['name' => $name]);
            }
            foreach (CertificateTemplate::DEFAULTS as $title => $body) {
                $institution->certificateTemplates()->create(compact('title', 'body'));
            }
        });
    }

    public function campuses()     { return $this->hasMany(Campus::class); }
    public function roles()        { return $this->hasMany(Role::class); }
    public function leaveTypes()   { return $this->hasMany(LeaveType::class); }
    public function expenseCategories() { return $this->hasMany(ExpenseCategory::class); }
    public function certificateTemplates() { return $this->hasMany(CertificateTemplate::class); }
    public function users()        { return $this->hasMany(User::class); }
    public function departments()  { return $this->hasMany(Department::class); }
    public function academicYears(){ return $this->hasMany(AcademicYear::class); }
    public function gradeLevels()  { return $this->hasMany(GradeLevel::class); }
    public function feeTypes()     { return $this->hasMany(FeeType::class); }
    public function announcements(){ return $this->hasMany(Announcement::class); }
    public function admissions()   { return $this->hasMany(Admission::class); }
    public function teachers()     { return $this->hasManyThrough(Teacher::class, User::class); }
    public function students()     { return $this->hasManyThrough(Student::class, User::class); }
}
