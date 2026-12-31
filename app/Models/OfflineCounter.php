<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A computer that may take fees without internet. */
class OfflineCounter extends Model
{
    use BelongsToCampus;

    protected $fillable = ['institution_id', 'campus_id', 'device', 'name', 'chosen_by', 'last_seen_at', 'stopped_at'];
    protected $casts    = ['last_seen_at' => 'datetime', 'stopped_at' => 'datetime'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function chooser()     { return $this->belongsTo(User::class, 'chosen_by'); }
    public function payments()    { return $this->hasMany(OfflinePayment::class); }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('stopped_at');
    }

    /** Has the computer's id in it, so two computers can never print the same number. resources/js/offline/fees.js builds the same. */
    public function receiptNumber(int $number): string
    {
        return "OFF{$this->id}-" . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
