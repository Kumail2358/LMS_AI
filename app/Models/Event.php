<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id','created_by','title','description','location',
        'starts_at','ends_at','color','audience','is_holiday',
    ];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_holiday' => 'boolean'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function creator()     { return $this->belongsTo(User::class, 'created_by'); }
}
