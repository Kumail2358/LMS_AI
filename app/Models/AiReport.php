<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the AI wrote about a school's month, with the figures it was given. */
class AiReport extends Model
{
    protected $fillable = ['institution_id', 'campus_id', 'month', 'with_money', 'figures', 'content', 'created_by'];
    protected $casts    = ['month' => 'date', 'with_money' => 'boolean', 'figures' => 'array', 'content' => 'array'];

    public function author() { return $this->belongsTo(User::class, 'created_by'); }
}
