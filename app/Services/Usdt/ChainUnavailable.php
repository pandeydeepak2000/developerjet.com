<?php

namespace App\Services\Usdt;

use RuntimeException;

/** A blockchain service did not answer properly. Nothing is lost: the same stretch is read again later. */
class ChainUnavailable extends RuntimeException
{
    /** Transfers are matched by time, so a wrong server clock would make every payment look too early or too late. */
    public static function unlessClockAgrees(int $chainTime): void
    {
        $minutes = (int) round((now()->getTimestamp() - $chainTime) / 60);
        if (abs($minutes) >= 2) {
            throw new self('The clock of this server is wrong by about '.abs($minutes).' minutes. Ask your host to correct it before you switch USDT on.');
        }
    }
}
