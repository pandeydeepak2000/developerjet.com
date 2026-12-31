<?php

namespace App\Support;

use phpseclib3\Crypt\Hash;
use phpseclib3\Math\BigInteger;

/** Checks and converts receiving addresses. Only public addresses are ever handled here, never a key. */
class UsdtAddress
{
    private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function valid(string $network, ?string $address): bool
    {
        $address = (string) $address;
        if (strcasecmp($address, (string) config("usdt.networks.{$network}.contract")) === 0) {
            return false; // the token's own contract: money sent there is lost
        }

        return match ($network) {
            'trc20' => self::tronHex($address) !== null,
            'bep20' => self::validBep20($address),
            default => false,
        };
    }

    /** Base58Check → 20-byte hex, or null when the checksum is wrong. */
    public static function tronHex(string $address): ?string
    {
        if (! preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $address)) {
            return null;
        }
        $number = new BigInteger(0);
        $base = new BigInteger(58);
        foreach (str_split($address) as $char) {
            $number = $number->multiply($base)->add(new BigInteger(strpos(self::ALPHABET, $char)));
        }
        $hex = str_pad($number->toHex(), 50, '0', STR_PAD_LEFT);
        $payload = substr($hex, 0, 42);
        $check = substr(hash('sha256', hash('sha256', (string) hex2bin($payload), true)), 0, 8);

        return strlen($hex) === 50 && str_starts_with($payload, '41') && hash_equals($check, substr($hex, 42)) ? substr($payload, 2) : null;
    }

    /** EIP-55: the mix of capital and small letters is the checksum, so an address without it is refused. */
    private static function validBep20(string $address): bool
    {
        if (! preg_match('/^0x[0-9a-fA-F]{40}$/', $address) || preg_match('/^0x0+$/', $address)) {
            return false;
        }

        return self::checksum($address) === $address;
    }

    public static function checksum(string $address): string
    {
        $plain = strtolower(substr($address, 2));
        $hash = bin2hex((new Hash('keccak256'))->hash($plain));
        $out = '0x';
        foreach (str_split($plain) as $i => $char) {
            $out .= hexdec($hash[$i]) >= 8 ? strtoupper($char) : $char;
        }

        return $out;
    }
}
