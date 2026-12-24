<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Invoice extends Model
{
    use BelongsToCampus, HasFactory;

    public const UNPAID = ['pending', 'partial', 'overdue'];

    protected $fillable = [
        'institution_id','campus_id','student_id','fee_type_id','academic_year_id','semester_id',
        'invoice_number','amount','discount','fine','net_amount','due_date','status','notes',
    ];
    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2', 'net_amount' => 'decimal:2'];

    public function institution()  { return $this->belongsTo(Institution::class); }
    public function student()      { return $this->belongsTo(Student::class); }
    public function feeType()      { return $this->belongsTo(FeeType::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function semester()     { return $this->belongsTo(Semester::class); }
    public function payments()     { return $this->hasMany(Payment::class); }

    /** The campus that billed it, which stays the same if the student moves later. */
    protected function defaultCampusId(): ?int
    {
        return $this->student?->campus_id;
    }

    /** Unpaid invoices past their due date, whatever their stored status says. */
    public function scopeOverdue($query)
    {
        return $query->unpaid()->whereDate('due_date', '<', today());
    }

    public function scopeUnpaid($query)
    {
        return $query->whereIn('status', self::UNPAID);
    }

    /** Status to show people: an unpaid invoice becomes overdue once its due date passes. */
    public function getDisplayStatusAttribute(): string
    {
        return $this->isOverdue() ? 'overdue' : $this->status;
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, self::UNPAID, true) && $this->due_date->lt(today());
    }

    public function amountPaid(): float
    {
        return (float) $this->payments()->where('status','success')->sum('amount');
    }

    public function amountDue(): float
    {
        return max(0, round((float) $this->net_amount - $this->amountPaid(), 2));
    }

    protected static function booted()
    {
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = 'INV-' . strtoupper(uniqid());
            }
        });
    }
}
