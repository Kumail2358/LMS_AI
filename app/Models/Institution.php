<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Institution extends Model
{
    use HasFactory;

    protected $fillable = [
        'name','code','logo','address','city','country',
        'phone','email','website','timezone','currency','is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    /** Format an amount in this institution's currency, e.g. "Rs. 1,500.00". */
    public function formatMoney(float|string|null $amount): string
    {
        $prefix = $this->currency === 'PKR' ? 'Rs.' : $this->currency;

        return $prefix . ' ' . number_format((float) $amount, 2);
    }

    public function users()        { return $this->hasMany(User::class); }
    public function departments()  { return $this->hasMany(Department::class); }
    public function academicYears(){ return $this->hasMany(AcademicYear::class); }
    public function gradeLevels()  { return $this->hasMany(GradeLevel::class); }
    public function feeTypes()     { return $this->hasMany(FeeType::class); }
    public function announcements(){ return $this->hasMany(Announcement::class); }
    public function admissions()   { return $this->hasMany(Admission::class); }
    public function teachers()     { return $this->hasManyThrough(Teacher::class, User::class); }
    public function students()     { return $this->hasManyThrough(Student::class, User::class); }
}
