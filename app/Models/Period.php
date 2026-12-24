<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A slot in a campus's school day, such as "Period 1" or "Break". */
class Period extends Model
{
    protected $fillable = ['campus_id', 'name', 'starts_at', 'ends_at', 'is_break'];
    protected $casts    = ['is_break' => 'boolean'];

    public function campus()  { return $this->belongsTo(Campus::class); }
    public function lessons() { return $this->hasMany(Lesson::class); }

    public function overlaps(Period $other): bool
    {
        return $this->starts_at < $other->ends_at && $other->starts_at < $this->ends_at;
    }
}
