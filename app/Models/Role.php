<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Admin, teacher, student and parent are built in and shared by every school.
 * Each school adds its own office roles and picks their permissions.
 */
class Role extends Model
{
    use HasFactory;

    public const PERMISSIONS = [
        'admissions.manage'    => 'Review applications and enrol students',
        'academics.manage'     => 'Set up years, grades, subjects, sections and courses',
        'students.view'        => 'View student records',
        'students.manage'      => 'Edit student profiles, promote classes and import students',
        'certificates.manage'  => 'Issue and cancel student certificates and change their wording',
        'attendance.manage'    => 'Mark and correct the daily register of every class',
        'staff.manage'         => 'Mark staff attendance, decide on leave and set leave types',
        'payroll.manage'       => 'See and set salaries, run the monthly payroll and mark it as paid',
        'exams.manage'         => 'Set up exams, grading and date sheets, correct marks and publish results',
        'records.manage'       => 'Add notes and activities to student records',
        'fees.view'            => 'View invoices and payments',
        'fees.manage'          => 'Create invoices and record payments',
        'expenses.manage'      => 'Write and cancel expense vouchers',
        'finance.view'         => 'See the income and expense report, with the total paid in salaries',
        'reports.view'         => 'See the monthly school report, and have AI write its summary',
        'messages.manage'      => 'Send messages to parents, choose how alerts go out and see the delivery log',
        'announcements.manage' => 'Post announcements and events',
        'users.manage'         => 'Create and manage teacher, student, parent and office accounts',
        'settings.manage'      => 'Change school settings and campuses',
    ];

    /** Permissions that make no sense without another one. */
    private const REQUIRES = ['students.manage' => 'students.view', 'records.manage' => 'students.view', 'fees.manage' => 'fees.view'];

    private const TEACHER_PERMISSIONS = ['students.view', 'records.manage', 'announcements.manage'];

    protected $fillable = ['name', 'slug', 'description', 'institution_id', 'permissions'];

    protected $casts = ['permissions' => 'array'];

    protected static function booted(): void
    {
        // Never built from the name, so no school role can pass for a built-in one.
        static::creating(function (Role $role) {
            $role->slug ??= 'staff-' . strtolower(Str::ulid());
        });
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    /** The built-in roles and the school's own. */
    public function scopeForInstitution(Builder $query, int $institutionId): void
    {
        $query->where(fn ($q) => $q->whereNull('institution_id')->orWhere('institution_id', $institutionId));
    }

    /** An office role made by a school, such as Principal or Accountant. */
    public function isOffice(): bool
    {
        return $this->institution_id !== null;
    }

    public function grants(string $permission): bool
    {
        return in_array($permission, $this->grantedPermissions(), true);
    }

    /** @return string[] */
    public function grantedPermissions(): array
    {
        return match (true) {
            $this->isOffice()          => $this->permissions ?? [],
            $this->slug === 'admin'    => array_keys(self::PERMISSIONS),
            $this->slug === 'teacher'  => self::TEACHER_PERMISSIONS,
            default                    => [],
        };
    }

    /** @param string[] $permissions */
    public static function withRequired(array $permissions): array
    {
        $required = array_intersect_key(self::REQUIRES, array_flip($permissions));

        return array_values(array_unique([...$permissions, ...array_values($required)]));
    }
}
