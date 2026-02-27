<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id','student_id','fee_type_id','academic_year_id','semester_id',
        'invoice_number','amount','discount','fine','net_amount','due_date','status','notes',
    ];
    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2', 'net_amount' => 'decimal:2'];

    public function institution()  { return $this->belongsTo(Institution::class); }
    public function student()      { return $this->belongsTo(Student::class); }
    public function feeType()      { return $this->belongsTo(FeeType::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function semester()     { return $this->belongsTo(Semester::class); }
    public function payments()     { return $this->hasMany(Payment::class); }

    public function isOverdue(): bool
    {
        return $this->status !== 'paid' && $this->due_date->isPast();
    }

    public function amountPaid(): float
    {
        return (float) $this->payments()->where('status','success')->sum('amount');
    }

    public function amountDue(): float
    {
        return (float) ($this->net_amount - $this->amountPaid());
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
