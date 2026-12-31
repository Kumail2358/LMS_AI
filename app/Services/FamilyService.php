<?php

namespace App\Services;

use App\Models\ParentGuardian;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Creates student and parent accounts, and joins brothers and sisters through a shared parent. */
class FamilyService
{
    /** @var array<string, int> */
    private array $roleIds = [];

    private ?string $unusablePassword = null;

    public function createStudent(int $institutionId, ?int $campusId, array $details, array $profile): Student
    {
        $user = $this->createAccount($institutionId, 'student', $details);

        return Student::create($profile + [
            'user_id'        => $user->id,
            'institution_id' => $institutionId,
            'campus_id'      => $campusId,
            'student_id'     => 'STU-' . str_pad($user->id, 6, '0', STR_PAD_LEFT),
            'admission_date' => today(),
        ]);
    }

    /**
     * Link a parent to a student, reusing the parent's account when the school already has it.
     *
     * @param array{name: string, relation?: ?string, phone?: ?string, email?: ?string} $details
     */
    public function linkGuardian(Student $student, array $details): ParentGuardian
    {
        $guardian = $this->findGuardian($student->institution_id, $details['email'] ?? null, $details['phone'] ?? null);

        $guardian ??= $this->createGuardian($student->institution_id, $details);

        return $this->attach($student, $guardian);
    }

    /** A new parent, for when the caller already knows that the school does not have them. */
    public function createGuardian(int $institutionId, array $details): ParentGuardian
    {
        $user = $this->createAccount($institutionId, 'parent', ['name' => $details['name'], 'email' => $details['email'] ?? null, 'phone' => $details['phone'] ?? null]);

        return ParentGuardian::create(['user_id' => $user->id, 'relation' => $details['relation'] ?? null, 'cnic' => $details['cnic'] ?? null,
            'emergency_phone' => $details['emergency_phone'] ?? $details['phone'] ?? null]);
    }

    public function attach(Student $student, ParentGuardian $guardian): ParentGuardian
    {
        if (!$guardian->students()->whereKey($student->id)->exists()) {
            $guardian->students()->attach($student->id, ['is_primary' => !$student->guardians()->exists()]);
        }

        return $guardian;
    }

    /** Email identifies a parent. Without a match, the same phone number in the same school means the same parent. */
    public function findGuardian(int $institutionId, ?string $email, ?string $phone): ?ParentGuardian
    {
        $parents = fn () => ParentGuardian::whereHas('user', fn ($q) => $q->where('institution_id', $institutionId));

        return ($email ? $parents()->whereHas('user', fn ($q) => $q->where('email', $email))->first() : null)
            ?? ($phone ? $parents()->whereHas('user', fn ($q) => $q->where('phone', Phone::normalise($phone))
                // Two different emails are two different people, even on one phone.
                ->when($email, fn ($q) => $q->whereNull('email')))->first() : null);
    }

    /** Is this email taken by someone who is not a parent at the school? */
    public function emailClashes(int $institutionId, ?string $email): bool
    {
        return $email && User::where('email', $email)->exists() && !$this->findGuardian($institutionId, $email, null);
    }

    private function createAccount(int $institutionId, string $role, array $details): User
    {
        // Nobody knows this password: people choose their own through the invitation email.
        // One hash serves a whole import, because each takes a noticeable fraction of a second.
        $this->unusablePassword ??= Hash::make(Str::random(40));

        return User::create($details + [
            'institution_id' => $institutionId,
            'role_id'        => $this->roleIds[$role] ??= Role::where('slug', $role)->firstOrFail()->id,
            'password'       => $this->unusablePassword,
            'is_active'      => true,
        ]);
    }
}
