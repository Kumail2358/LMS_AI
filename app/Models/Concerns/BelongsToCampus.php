<?php

namespace App\Models\Concerns;

use App\Models\Campus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** For records that belong to one campus of a school. */
trait BelongsToCampus
{
    public static function bootBelongsToCampus(): void
    {
        // A returned value would stop the model's other "creating" listeners, so return nothing.
        static::creating(function ($model) {
            $model->campus_id ??= $model->defaultCampusId();
        });
    }

    /** A school's first campus is its default. */
    protected function defaultCampusId(): ?int
    {
        return Campus::where('institution_id', $this->institution_id)->min('id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /** Records of the user's school, limited to their campus when they have one. */
    public function scopeForStaff(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('institution_id'), $user->institution_id)
            ->when($user->campus_id, fn ($q, $id) => $q->where($this->qualifyColumn('campus_id'), $id));
    }

    public function isInScopeOf(User $user): bool
    {
        return $this->institution_id === $user->institution_id
            && ($user->campus_id === null || $user->campus_id === $this->campus_id);
    }
}
