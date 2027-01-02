<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Takes a percentage or a fixed amount a month off the bills of the students who hold it. */
class Scholarship extends Model
{
    use HasFactory;

    public const KINDS = ['percent' => 'Percentage of the fees', 'amount' => 'Fixed amount every month'];

    protected $fillable = ['institution_id','name','description','discount_percent','discount_amount','is_active'];
    protected $casts    = ['is_active' => 'boolean', 'discount_percent' => 'decimal:2', 'discount_amount' => 'decimal:2'];

    public function institution() { return $this->belongsTo(Institution::class); }

    public function students()
    {
        return $this->belongsToMany(Student::class, 'student_scholarships')->using(StudentScholarship::class)
            ->withPivot('awarded_date', 'expiry_date')->withTimestamps();
    }

    /** The fees it takes from. None means the whole bill. */
    public function feeTypes() { return $this->belongsToMany(FeeType::class)->orderBy('fee_types.id'); }

    /** "Tuition Fee and Lab Fee", or "the whole bill" */
    public function getScopeAttribute(): string
    {
        return $this->feeTypes->pluck('name')->join(', ', ' and ') ?: 'the whole bill';
    }

    public function getKindAttribute(): string
    {
        return $this->discount_amount > 0 ? 'amount' : 'percent';
    }

    public function getValueAttribute(): float
    {
        return (float) ($this->kind === 'amount' ? $this->discount_amount : $this->discount_percent);
    }

    public function discountOn(float $amount): float
    {
        return $this->kind === 'amount' ? $this->value : round($amount * $this->value / 100, 2);
    }
}
