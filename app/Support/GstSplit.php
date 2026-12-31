<?php

namespace App\Support;

/**
 * Splits the GST of an invoice into CGST + SGST (client in our own state) or IGST (another state or country). Stored with
 * the invoice for the accountant's export only: pages, PDFs and emails always print one "18.00% GST" line.
 */
class GstSplit
{
    /** GST state codes (first two digits of a GSTIN). */
    private const STATES = [
        '01' => 'jammukashmir', '02' => 'himachalpradesh', '03' => 'punjab', '04' => 'chandigarh', '05' => 'uttarakhand', '06' => 'haryana',
        '07' => 'delhi', '08' => 'rajasthan', '09' => 'uttarpradesh', '10' => 'bihar', '11' => 'sikkim', '12' => 'arunachalpradesh',
        '13' => 'nagaland', '14' => 'manipur', '15' => 'mizoram', '16' => 'tripura', '17' => 'meghalaya', '18' => 'assam', '19' => 'westbengal',
        '20' => 'jharkhand', '21' => 'odisha', '22' => 'chhattisgarh', '23' => 'madhyapradesh', '24' => 'gujarat',
        '26' => 'dadraandnagarhavelianddamananddiu', '27' => 'maharashtra',
        '29' => 'karnataka', '30' => 'goa', '31' => 'lakshadweep', '32' => 'kerala', '33' => 'tamilnadu', '34' => 'puducherry',
        '35' => 'andamannicobarislands', '36' => 'telangana', '37' => 'andhrapradesh', '38' => 'ladakh',
    ];

    /** @return array{cgst: int, sgst: int, igst: int, state: ?string}|null */
    public static function for(int $taxMinor, array $customer, ?string $sellerGstin): ?array
    {
        if ($taxMinor <= 0) {
            return null;
        }
        $seller = self::code($sellerGstin);
        $foreign = ! empty($customer['billing_country']) && $customer['billing_country'] !== 'IN';
        // No address on record: the place of supply is the seller's own state.
        $client = self::code($customer['gstin'] ?? null) ?? self::fromName($customer['billing_state'] ?? null) ?? $seller;

        if ($foreign || $client !== $seller) {
            return ['cgst' => 0, 'sgst' => 0, 'igst' => $taxMinor, 'state' => $foreign ? null : $client];
        }
        $half = intdiv($taxMinor, 2);

        return ['cgst' => $half, 'sgst' => $taxMinor - $half, 'igst' => 0, 'state' => $client];
    }

    private static function code(?string $gstin): ?string
    {
        $code = substr((string) $gstin, 0, 2);

        return isset(self::STATES[$code]) ? $code : null;
    }

    private static function fromName(?string $state): ?string
    {
        $name = str_replace('and', '', (string) preg_replace('/[^a-z]/', '', strtolower((string) $state)));
        foreach (self::STATES as $code => $known) {
            if ($name !== '' && str_replace('and', '', $known) === $name) {
                return (string) $code;
            }
        }

        return null;
    }
}
