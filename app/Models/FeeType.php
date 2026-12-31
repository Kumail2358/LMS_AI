<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FeeType extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id','name','description','default_amount','frequency','is_mandatory','is_tuition'];
    protected $casts    = ['is_mandatory' => 'boolean', 'is_tuition' => 'boolean', 'default_amount' => 'decimal:2'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function invoices()    { return $this->hasMany(Invoice::class); }
}
