<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A payment voucher. It is never edited: a wrong one is cancelled and written again. */
class Expense extends Model
{
    use BelongsToCampus;

    protected $fillable = ['institution_id', 'campus_id', 'expense_category_id', 'number', 'spent_on', 'payee', 'description', 'amount', 'method',
        'reference', 'bill_path', 'bill_name', 'recorded_by', 'cancelled_at', 'cancelled_by', 'cancel_reason'];
    protected $casts = ['spent_on' => 'date', 'amount' => 'float', 'cancelled_at' => 'datetime'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function category()    { return $this->belongsTo(ExpenseCategory::class, 'expense_category_id'); }
    public function recorder()    { return $this->belongsTo(User::class, 'recorded_by'); }
    public function canceller()   { return $this->belongsTo(User::class, 'cancelled_by'); }

    /** Vouchers that count. */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    public function getVoucherNumberAttribute(): string
    {
        return 'V-' . str_pad($this->number, 5, '0', STR_PAD_LEFT);
    }

    public function getMethodLabelAttribute(): string
    {
        return Payment::OFFICE_METHODS[$this->method];
    }
}
