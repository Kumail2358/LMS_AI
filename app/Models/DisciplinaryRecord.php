<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DisciplinaryRecord extends Model
{
    use HasFactory;

    protected $fillable = ['student_id','reported_by','type','description','incident_date','action_taken','is_visible_to_parent'];
    protected $casts    = ['incident_date' => 'date', 'is_visible_to_parent' => 'boolean'];

    public function student()    { return $this->belongsTo(Student::class); }
    public function reportedBy() { return $this->belongsTo(User::class, 'reported_by'); }
}
