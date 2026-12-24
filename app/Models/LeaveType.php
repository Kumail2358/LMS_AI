<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $fillable = ['institution_id', 'name', 'days_per_year', 'is_paid'];
    protected $casts    = ['days_per_year' => 'integer', 'is_paid' => 'boolean'];

    public function requests() { return $this->hasMany(LeaveRequest::class); }
}
