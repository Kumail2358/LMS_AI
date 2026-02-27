<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PaymentMethod extends Model
{
    use HasFactory;

    protected $fillable = ['user_id','type','label','provider','last4','expiry','is_default','token'];
    protected $casts    = ['is_default' => 'boolean'];
    protected $hidden   = ['token'];

    public function user()     { return $this->belongsTo(User::class); }
    public function payments() { return $this->hasMany(Payment::class); }
}
