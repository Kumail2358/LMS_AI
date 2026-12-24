<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;

/** A fingerprint or face machine that staff scan at. */
class AttendanceDevice extends Model
{
    use BelongsToCampus;

    protected $fillable = ['institution_id', 'campus_id', 'name', 'serial', 'stamp', 'last_seen_at', 'problem'];
    protected $casts    = ['last_seen_at' => 'datetime'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function scans()       { return $this->hasMany(StaffScan::class); }

    /** Devices call at least every minute or so when they are connected. */
    public function isOnline(): bool
    {
        return (bool) $this->last_seen_at?->gt(now()->subMinutes(5));
    }
}
