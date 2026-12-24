<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffScan extends Model
{
    public $timestamps = false;

    protected $fillable = ['attendance_device_id', 'number', 'user_id', 'scanned_at'];
    protected $casts    = ['scanned_at' => 'datetime'];

    public function device() { return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id'); }
    public function user()   { return $this->belongsTo(User::class); }

    /** Devices may show 0007 for 7. */
    public static function normalise(string $number): string
    {
        return ctype_digit($number) ? (ltrim($number, '0') ?: '0') : $number;
    }
}
