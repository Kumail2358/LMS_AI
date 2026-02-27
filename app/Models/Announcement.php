<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Announcement extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id','created_by','title','body','audience','priority',
        'category','attachment','published_at','expires_at','send_email','send_push',
    ];
    protected $casts = ['published_at' => 'datetime', 'expires_at' => 'datetime', 'send_email' => 'boolean', 'send_push' => 'boolean'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function creator()     { return $this->belongsTo(User::class, 'created_by'); }

    public function scopePublished($query)
    {
        return $query->where('published_at', '<=', now())
                     ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function scopeForAudience($query, string $role)
    {
        return $query->where(fn($q) => $q->where('audience','all')->orWhere('audience',$role));
    }
}
