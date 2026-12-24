<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Salary extends Model
{
    public const KINDS = ['allowance' => 'Allowance', 'deduction' => 'Deduction'];

    protected $fillable = ['user_id', 'basic', 'items', 'starts_on', 'ends_on', 'account'];
    protected $casts    = ['basic' => 'float', 'items' => 'array', 'starts_on' => 'date', 'ends_on' => 'date'];

    public function user() { return $this->belongsTo(User::class); }

    /** Pay for a full month before any deduction. */
    public function gross(): float
    {
        return $this->basic + collect($this->items)->where('kind', 'allowance')->sum('amount');
    }
}
