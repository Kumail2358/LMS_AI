<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Announcement extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id','created_by','title','body','audience','priority',
        'category','attachment','published_at','expires_at','send_email','send_push',
    ];
    protected $casts = ['published_at' => 'datetime', 'expires_at' => 'datetime', 'send_email' => 'boolean', 'send_push' => 'boolean'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function creator()     { return $this->belongsTo(User::class, 'created_by'); }

    public function scopePublished($query)
    {
        return $query->where('published_at', '<=', now())
                     ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Limit to what a role may read. Takes a role slug: admin, teacher, student or parent. */
    public function scopeForAudience($query, ?string $role)
    {
        if ($role === 'admin') {
            return $query;
        }

        return $query->whereIn('audience', self::audiencesFor($role));
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->isAdmin()
            || $this->created_by === $user->id
            || in_array($this->audience, self::audiencesFor($user->role?->slug), true);
    }

    public function isManageableBy(User $user): bool
    {
        return $user->isAdmin() || ($user->can('announcements.manage') && $this->created_by === $user->id);
    }

    /** Roles are singular ("parent") while audiences are plural ("parents"). */
    public static function audiencesFor(?string $role): array
    {
        return match ($role) {
            'teacher' => ['all', 'teachers', 'staff'],
            'student' => ['all', 'students'],
            'parent'  => ['all', 'parents'],
            null      => ['all'],
            // The admin and the school's own office roles.
            default   => ['all', 'staff'],
        };
    }
}
