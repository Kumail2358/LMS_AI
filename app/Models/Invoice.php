<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    use BelongsToCampus, HasFactory;

    public const UNPAID = ['pending', 'partial', 'overdue'];

    protected $fillable = [
        'institution_id','campus_id','student_id','fee_type_id','academic_year_id','semester_id',
        'invoice_number','amount','discount','fine','net_amount','due_date','status','notes',
        'billing_month','late_fine','late_fine_waived','discount_lines',
    ];
    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2', 'net_amount' => 'decimal:2',
        'billing_month' => 'date', 'late_fine' => 'decimal:2', 'late_fine_waived' => 'boolean', 'discount_lines' => 'array'];

    public function institution()  { return $this->belongsTo(Institution::class); }
    public function student()      { return $this->belongsTo(Student::class); }
    public function feeType()      { return $this->belongsTo(FeeType::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function semester()     { return $this->belongsTo(Semester::class); }
    public function items()        { return $this->hasMany(InvoiceItem::class); }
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

    /** Loads the paid total with the invoices, so a list does not run one query per row. */
    public function scopeWithPaid($query)
    {
        return $query->withSum(['payments as paid_total' => fn ($q) => $q->where('status', 'success')], 'amount');
    }

    /** Oldest first, by the month a bill is for, because a past month may be billed late. */
    public static function inPayingOrder(EloquentCollection $invoices): EloquentCollection
    {
        return $invoices->sortBy(fn (self $invoice) => [$invoice->month()->format('Y-m'), $invoice->due_date->format('Y-m-d'), $invoice->id])->values();
    }

    /** The month a bill counts towards. One made by hand counts towards the month it is due. */
    public function month(): CarbonInterface
    {
        return $this->billing_month ?? $this->due_date;
    }

    /** The stamp for a bill with nothing left to pay: CASH when all of it was paid in cash, otherwise PAID. */
    public function stamp(): ?string
    {
        if ($this->status !== 'paid') {
            return null;
        }
        $payments = $this->payments->where('status', 'success');

        return $payments->isNotEmpty() && $payments->every('gateway', 'cash') ? 'CASH' : 'PAID';
    }

    /** The part of the bill that is tuition, which is all a half fee takes from. */
    public function tuition(): float
    {
        if (!$this->billing_month) {
            return $this->feeType?->is_tuition ? (float) $this->amount : 0;
        }

        return round((float) $this->items()->whereRelation('feeType', 'is_tuition', true)->sum('amount'), 2);
    }

    /**
     * What the bill comes to for each fee once the discounts are off, by fee name. Fines come last, so
     * a fine added later does not move money that was already counted under a fee.
     *
     * @return array<string, float>
     */
    public function netByFee(): array
    {
        $lines = $this->items->isEmpty()
            ? [['name' => $this->feeType->name ?? 'Fees', 'tuition' => (bool) $this->feeType?->is_tuition, 'left' => self::cents($this->amount)]]
            : $this->items->map(fn (InvoiceItem $item) => ['name' => $item->feeType->name ?? $item->name,
                'tuition' => (bool) $item->feeType?->is_tuition, 'left' => self::cents($item->amount)])->all();

        // Half fee comes off tuition. Every other discount comes off all fees, in proportion.
        $half = min(self::cents(collect($this->discount_lines)->where('tuition', true)->sum('amount')), array_sum(array_column(array_filter($lines, fn ($line) => $line['tuition']), 'left')));
        foreach ([[$half, true], [self::cents($this->discount) - $half, false]] as [$off, $tuitionOnly]) {
            $total = array_sum(array_map(fn ($line) => $line['tuition'] || !$tuitionOnly ? $line['left'] : 0, $lines));
            $seen  = $taken = 0;
            foreach ($lines as &$line) {
                if ($total > 0 && ($line['tuition'] || !$tuitionOnly)) {
                    $seen         += $line['left'];
                    $share         = (int) round(min($off, $total) * $seen / $total) - $taken;
                    $line['left'] -= $share;
                    $taken        += $share;
                }
            }
            unset($line);
        }

        $net = [];
        foreach ([...$lines, ['name' => 'Fines', 'left' => self::cents($this->fine) + self::cents($this->late_fine)]] as $line) {
            $net[$line['name']] = ($net[$line['name']] ?? 0) + $line['left'];
        }

        return array_map(fn (int $cents) => $cents / 100, array_filter($net));
    }

    /** Whole cents, so that shares always add up to the amount. */
    private static function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * How a payment on this bill divides over its fees. The bill's payments fill the fees in order.
     *
     * @return array<string, float>
     */
    public function shareOut(Payment $payment): array
    {
        $before = self::cents($this->payments->where('status', 'success')->where('id', '<', $payment->id)->sum('amount'));
        $left   = self::cents($payment->amount);
        $shares = [];

        foreach ($this->netByFee() as $fee => $amount) {
            $room   = self::cents($amount);
            $past   = min($before, $room);
            $before -= $past;
            $used   = min($left, $room - $past);
            $left  -= $used;
            if ($used > 0) {
                $shares[$fee] = $used / 100;
            }
        }

        // More money than the bill asks for, such as when a fine was taken off after it was paid.
        return $left > 0 ? $shares + ['Other' => $left / 100] : $shares;
    }

    /** What the bill is for: "January 2027 Fees", or the name of its one fee. */
    public function getTitleAttribute(): string
    {
        return $this->billing_month ? $this->billing_month->format('F Y') . ' Fees' : ($this->feeType->name ?? 'Fees');
    }

    /** What parents type in their bank or wallet app. Empty when the school does not take 1BILL. */
    public function oneBillNumber(): ?string
    {
        return $this->institution->takesOneBill() ? $this->institution->onebill_prefix . self::referenceFor($this->id) : null;
    }

    /** The id and a check digit, so one mistyped digit does not find another family's challan. */
    public static function referenceFor(int $id): string
    {
        $digits = str_pad((string) $id, 9, '0', STR_PAD_LEFT);

        return $digits . self::checkDigit($digits);
    }

    public static function idFromReference(string $reference): ?int
    {
        return preg_match('/^\d{10,14}$/', $reference) && self::checkDigit(substr($reference, 0, -1)) === substr($reference, -1)
            ? (int) substr($reference, 0, -1)
            : null;
    }

    /** Luhn, the same check that bank cards use. */
    private static function checkDigit(string $digits): string
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $position => $digit) {
            $value = (int) $digit * ($position % 2 === 0 ? 2 : 1);
            $sum  += $value > 9 ? $value - 9 : $value;
        }

        return (string) ((10 - $sum % 10) % 10);
    }

    /** @return Collection<int, array{name: string, amount: string}> */
    public function lines(): Collection
    {
        return $this->items->isEmpty()
            ? collect([['name' => $this->title, 'amount' => $this->amount]])
            : $this->items->map(fn (InvoiceItem $item) => ['name' => $item->name, 'amount' => $item->amount]);
    }

    /** @return Collection<int, array{name: string, amount: string|float}> what makes up the discount, such as each scholarship */
    public function discounts(): Collection
    {
        return collect($this->discount_lines ?: ($this->discount > 0 ? [['name' => 'Discount', 'amount' => $this->discount]] : []));
    }

    /** The discount the office typed on a bill made by hand. A monthly challan never has one. */
    public function typedDiscount(): float
    {
        if ($this->billing_month) {
            return 0;
        }

        return (float) ($this->discount_lines ? collect($this->discount_lines)->where('typed', true)->sum('amount') : $this->discount);
    }

    /** @return array<int, float> what these bills take off, by scholarship */
    public static function takenBy(Collection $invoices): array
    {
        return $invoices->where('status', '!=', 'waived')->flatMap(fn (self $invoice) => $invoice->discount_lines ?? [])
            ->whereNotNull('scholarship_id')->groupBy('scholarship_id')->map->sum('amount')->all();
    }

    /** The late fine the school's rule gives on a date. Null when the rule does not touch this bill. */
    private function lateFineOn(CarbonInterface $on): ?float
    {
        $school = $this->institution;

        if ($this->late_fine_waived || !in_array($this->status, self::UNPAID, true)
            || $school->late_fine_type === 'none' || $this->due_date->lt($school->late_fine_from)) {
            return null;
        }

        $daysLate = max(0, (int) $this->due_date->diffInDays($on->copy()->startOfDay()) - $school->late_fine_grace_days);
        $fine     = match (true) {
            $daysLate === 0                     => 0,
            $school->late_fine_type === 'fixed' => (float) $school->late_fine_amount,
            default                             => min($daysLate * $school->late_fine_amount, $school->late_fine_max ?? INF),
        };

        // Never drop below what the family has already paid.
        return round(max($fine, $this->amountPaid() - $this->beforeLateFine()), 2);
    }

    private function beforeLateFine(): float
    {
        return (float) $this->amount - (float) $this->discount + (float) $this->fine;
    }

    /**
     * Set the late fine the school's rule gives on a date. It is worked out afresh each time, so running
     * it twice adds nothing, and a payment made last week is judged by last week's fine.
     */
    public function updateLateFine(CarbonInterface $on): bool
    {
        $fine = $this->lateFineOn($on);
        if ($fine === null) {
            return false;
        }

        $this->late_fine  = $fine;
        $this->net_amount = round($this->beforeLateFine() + $fine, 2);

        return $this->isDirty() && $this->save();
    }

    /** What will be due on a date if nothing is paid before it. */
    public function dueOn(CarbonInterface $on): float
    {
        $fine = $this->lateFineOn($on);

        return $fine === null ? $this->amountDue() : max(0, round($this->beforeLateFine() + $fine - $this->amountPaid(), 2));
    }

    /** Bring late fines up to date for one school, or for all of them. Returns how many invoices changed. */
    public static function applyLateFines(?Institution $school = null): int
    {
        $changed = 0;

        self::overdue()
            ->whereHas('institution', fn ($q) => $q->where('late_fine_type', '!=', 'none'))
            ->when($school, fn ($q) => $q->where('institution_id', $school->id))
            ->select('id')
            ->chunkById(200, function ($invoices) use (&$changed) {
                foreach ($invoices as $invoice) {
                    // Locked, so a payment being recorded at the same moment is not overwritten.
                    $changed += (int) DB::transaction(fn () => self::whereKey($invoice->id)->lockForUpdate()->first()?->updateLateFine(today()) ?? false);
                }
            });

        return $changed;
    }

    /** Everything the printed challan needs, including what each student still owes from before. */
    public static function printData(EloquentCollection $invoices): array
    {
        $invoices->load(['student.user', 'student.gradeLevel', 'student.guardians.user', 'items', 'feeType', 'campus', 'institution', 'payments']);

        $arrears = self::whereIn('student_id', $invoices->pluck('student_id'))->unpaid()->withPaid()->get()->groupBy('student_id');

        return [
            'invoices' => $invoices->sortBy([['student.gradeLevel.order', 'asc'], ['student.user.name', 'asc']]),
            'arrears'  => $invoices->mapWithKeys(fn (self $invoice) => [$invoice->id => $arrears->get($invoice->student_id, collect())
                ->filter(fn (self $other) => !$other->is($invoice) && $other->due_date->lt($invoice->due_date))
                ->sum(fn (self $other) => $other->amountDue())]),
        ];
    }

    public function amountPaid(): float
    {
        if (array_key_exists('paid_total', $this->attributes)) {
            return (float) $this->attributes['paid_total'];
        }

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
