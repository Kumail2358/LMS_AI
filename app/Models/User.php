<?php

namespace App\Models;

use App\Notifications\AccountInvitation;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'institution_id', 'role_id', 'campus_id',
        'phone', 'avatar', 'gender', 'date_of_birth', 'nationality',
        'address', 'is_active', 'sso_provider', 'sso_id', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'date_of_birth'     => 'date',
            'is_active'         => 'boolean',
            'password'          => 'hashed',
        ];
    }

    /** Stored one way, so the same number is always recognised. */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => Phone::normalise($value));
    }

    // ── Relationships ──────────────────────────────────────────────────────────

    public function institution(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function role(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Where a member of staff works. Empty means every campus. */
    public function campus(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    public function student(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function guardian(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ParentGuardian::class);
    }

    public function notifications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function sentMessages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function receivedMessages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Message::class, 'receiver_id');
    }

    // ── Account emails ─────────────────────────────────────────────────────────

    /** Email a link that lets a new user choose their password. Returns false if it could not be sent. */
    public function sendInvitation(): bool
    {
        // The "log" mailer accepts messages but never delivers them.
        if (!$this->email || config('mail.default') === 'log') {
            return false;
        }

        try {
            $this->notify(new AccountInvitation(Password::broker('invitations')->createToken($this)));

            return true;
        } catch (TransportExceptionInterface $e) {
            report($e);

            return false;
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    public function hasPermission(string $permission): bool
    {
        return (bool) $this->role?->grants($permission);
    }

    /** Works in the school office: an admin, or anyone with a role the school made. */
    public function isOfficeStaff(): bool
    {
        return $this->isAdmin() || (bool) $this->role?->isOffice();
    }

    /** Teachers and office staff: the accounts that can be limited to a campus. */
    public function isStaff(): bool
    {
        return $this->isTeacher() || $this->isOfficeStaff();
    }

    /** The accounts isStaff() is true for. */
    public function scopeStaff(Builder $query): void
    {
        $query->whereHas('role', fn ($q) => $q->whereNotNull('institution_id')->orWhereIn('slug', ['admin', 'teacher']));
    }

    /**
     * May this user give someone the role, or manage an account that has it? Only roles
     * with no more power than their own, so nobody can promote themselves through it.
     */
    public function canAssign(?Role $role): bool
    {
        return match (true) {
            $this->isAdmin(), $role === null => $this->hasPermission('users.manage'),
            $role->isOffice()                => $this->hasPermission('users.manage')
                && !array_diff($role->grantedPermissions(), $this->role->grantedPermissions()),
            default                          => $role->slug !== 'admin' && $this->hasPermission('users.manage'),
        };
    }

    /** Accounts a user manager can see: their school, limited to their campus when they have one. */
    public function scopeForStaff(Builder $query, User $user): void
    {
        $query->where('institution_id', $user->institution_id)
            ->when($user->campus_id, fn ($q, $id) => $q->where(fn ($q) => $q
                ->where('campus_id', $id)
                ->orWhereHas('student', fn ($q) => $q->where('campus_id', $id))
                ->orWhereHas('guardian.students', fn ($q) => $q->where('campus_id', $id))));
    }

    public function hasRole(string $slug): bool
    {
        return $this->role?->slug === $slug;
    }

    public function isAdmin(): bool    { return $this->hasRole('admin'); }
    public function isTeacher(): bool  { return $this->hasRole('teacher'); }
    public function isStudent(): bool  { return $this->hasRole('student'); }
    public function isParent(): bool   { return $this->hasRole('parent'); }
}
