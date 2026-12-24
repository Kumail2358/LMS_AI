<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person's pay for one month. Only a draft can change. */
class Payslip extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'final' => 'Final', 'paid' => 'Paid'];

    protected $fillable = ['institution_id', 'user_id', 'month', 'lines', 'adjustments', 'days', 'earnings', 'deductions', 'net', 'account', 'status', 'paid_on', 'updated_by'];
    protected $casts    = ['month' => 'date', 'paid_on' => 'date', 'lines' => 'array', 'adjustments' => 'array', 'days' => 'array',
        'earnings' => 'float', 'deductions' => 'float', 'net' => 'float'];
    protected $attributes = ['adjustments' => '[]', 'status' => 'draft'];

    public function user()        { return $this->belongsTo(User::class); }
    public function institution() { return $this->belongsTo(Institution::class); }

    /** Every line of the payslip. Deductions are below zero. */
    public function allLines(): array
    {
        return [...$this->lines, ...$this->adjustments];
    }

    public function addUp(): static
    {
        $amounts = collect($this->allLines())->pluck('amount');

        return $this->fill([
            'earnings'   => round($amounts->filter(fn ($amount) => $amount > 0)->sum(), 2),
            'deductions' => round(-$amounts->filter(fn ($amount) => $amount < 0)->sum(), 2),
            'net'        => round($amounts->sum(), 2),
        ]);
    }
}
