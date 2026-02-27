<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Scholarship extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id','name','description','discount_percent','discount_amount','is_active'];
    protected $casts    = ['is_active' => 'boolean'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function students()    { return $this->belongsToMany(Student::class, 'student_scholarships')->withPivot('awarded_date','expiry_date'); }
}
