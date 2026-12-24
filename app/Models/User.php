<?php

namespace App\Models;

use App\Notifications\AccountInvitation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'institution_id', 'role_id',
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

    // ── Relationships ──────────────────────────────────────────────────────────

    public function institution(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function role(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class);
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
        if (config('mail.default') === 'log') {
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

    public function hasRole(string $slug): bool
    {
        return $this->role?->slug === $slug;
    }

    public function isAdmin(): bool    { return $this->hasRole('admin'); }
    public function isTeacher(): bool  { return $this->hasRole('teacher'); }
    public function isStudent(): bool  { return $this->hasRole('student'); }
    public function isParent(): bool   { return $this->hasRole('parent'); }
}
