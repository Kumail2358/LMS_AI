<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FeeType extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id','name','description','default_amount','frequency','is_mandatory','is_tuition'];
    protected $casts    = ['is_mandatory' => 'boolean', 'is_tuition' => 'boolean', 'default_amount' => 'decimal:2'];

    /** The usual parts of a monthly fee, offered to a school that does not have them yet. */
    public const USUAL = [
        ['name' => 'Tuition Fee', 'is_mandatory' => true, 'is_tuition' => true],
        ['name' => 'Paper / Lab / Exam Fee', 'is_mandatory' => true, 'is_tuition' => false],
        ['name' => 'Transport Fee', 'is_mandatory' => false, 'is_tuition' => false],
    ];

    /** The students who pay it, when it is optional. */
    public function students()    { return $this->belongsToMany(Student::class); }
    public function institution() { return $this->belongsTo(Institution::class); }
    public function invoices()    { return $this->hasMany(Invoice::class); }
}
