<?php

namespace App\Support;

/**
 * Takes discounts off the fees of one bill, one after another. A discount comes off the fees it is for, in
 * proportion to what is left of each, and never takes more than that. Counted in whole cents, so that the
 * shares always add up to the discount.
 *
 * A discount is for tuition alone when it has "tuition", for the fee types in "fees" when it has those, and
 * otherwise for the whole bill. That is how it is kept in an invoice's discount_lines.
 */
class FeeShares
{
    /** @var int[] cents, by the position of the fee */
    private array $left;

    /** @param array<int, array{id: ?int, tuition: bool, amount: mixed}> $fees */
    public function __construct(private array $fees)
    {
        $this->fees = array_values($fees);
        $this->left = array_map(fn (array $fee) => self::cents($fee['amount']), $this->fees);
    }

    /** The full price of the fees a discount is for, before anything came off. */
    public function total(array $discount = []): float
    {
        return array_sum(array_map(fn (int $index) => self::cents($this->fees[$index]['amount']), $this->covered($discount))) / 100;
    }

    /** @return float what really came off, which is less when the fees run out */
    public function take(float $amount, array $discount = []): float
    {
        $covered = $this->covered($discount);
        $total   = array_sum(array_map(fn (int $index) => $this->left[$index], $covered));
        $off     = max(0, min(self::cents($amount), $total));
        $seen    = $taken = 0;

        foreach ($off > 0 ? $covered : [] as $index) {
            $seen  += $this->left[$index];
            $share  = (int) round($off * $seen / $total) - $taken;
            $taken += $share;
            $this->left[$index] -= $share;
        }

        return $off / 100;
    }

    /** @return int[] cents left of each fee, in the order the fees were given */
    public function left(): array
    {
        return $this->left;
    }

    public static function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /** @return int[] positions of the fees */
    private function covered(array $discount): array
    {
        return array_keys(array_filter($this->fees, fn (array $fee) => match (true) {
            !empty($discount['tuition']) => $fee['tuition'],
            !empty($discount['fees'])    => in_array($fee['id'], $discount['fees']),
            default                      => true,
        }));
    }
}
