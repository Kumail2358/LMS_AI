<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AdmissionDocument extends Model
{
    use HasFactory;

    protected $fillable = ['admission_id','document_type','file_path','original_name','status'];

    public function admission() { return $this->belongsTo(Admission::class); }
}
