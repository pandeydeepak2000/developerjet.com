<?php

namespace App\Services\Usdt;

/** Reads confirmed transfers of the real USDT contract to one of our addresses. Read-only: no key, no signing. */
interface ChainReader
{
    /**
     * @param  ?string  $cursor  where the last reading stopped; null = start at $since (unix time)
     * @param  callable(string $hash, int $seen): bool  $known  true when these transfers are already stored
     * @return array{transfers: list<array{hash: string, index: int, from: ?string, units: string, time: int}>, cursor: string, until: int}
     *
     * @throws ChainUnavailable
     */
    public function read(string $address, ?string $cursor, int $since, callable $known): array;

    /** One harmless question, for the Test button. */
    public function ping(string $address): string;
}
