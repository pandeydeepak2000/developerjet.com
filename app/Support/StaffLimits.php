<?php

namespace App\Support;

/**
 * Validation rules for the amounts and counts staff can type. A larger number is refused, never cut down: money is stored
 * as paise in 64 bits and most counters are 16-bit columns, so an endless number would overflow or fail on MySQL.
 */
class StaffLimits
{
    /** ₹1 crore for one price, fee or cost (the same limit as order payments and invoice lines). */
    public const MAX_RUPEES = 10_000_000;

    /** The largest value of an unsigned small integer column. */
    public const MAX_SMALL = 65_535;

    /** For counters in 32-bit columns (stock, supplier storage in GB). */
    public const MAX_COUNT = 1_000_000;

    /** Rupees, as typed. */
    public static function money(): string
    {
        return 'nullable|numeric|min:0|max:'.self::MAX_RUPEES;
    }

    public static function count(int $min = 0, int $max = self::MAX_SMALL): string
    {
        return "nullable|integer|min:{$min}|max:{$max}";
    }
}
