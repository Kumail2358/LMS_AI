<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    /** Starting points for a new school. It can change or delete them. */
    public const DEFAULTS = ['Rent', 'Electricity, gas and water', 'Stationery and printing', 'Repairs', 'Transport', 'Other'];

    protected $fillable = ['institution_id', 'name'];

    public function expenses() { return $this->hasMany(Expense::class); }
}
