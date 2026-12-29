<?php

namespace RazorpayKit;

use InvalidArgumentException;

/** GST for the receipt. All amounts are in paise and add up to exactly what the customer paid. */
class Tax
{
    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
        '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    ];

    /**
     * The tax details saved with a payment, so a later config change does not alter old receipts.
     * Null when no rate is set.
     *
     * @param  array{rate?: int|float|string|null, code?: string|null, customer_gstin?: string|null, customer_state?: string|null}  $given
     */
    public static function details(array $given = []): ?array
    {
        $config = array_filter((array) config('razorpay.tax'), fn ($value) => $value !== null && $value !== '');
        $rate = $given['rate'] ?? $config['rate'] ?? null;
        if ($rate === null || $rate === '') {
            return null;
        }
        if (! is_numeric($rate) || $rate < 0 || $rate > 100) {
            throw new InvalidArgumentException("Invalid GST rate: {$rate}. Use 18 for 18%.");
        }

        $customerGstin = strtoupper(trim($given['customer_gstin'] ?? ''));
        if ($customerGstin !== '' && ! self::validGstin($customerGstin)) {
            throw new InvalidArgumentException("Invalid customer GSTIN: {$customerGstin}. Check it with Tax::validGstin() first.");
        }

        $gstin = strtoupper($config['gstin'] ?? '');
        $seller = substr($gstin, 0, 2);
        // The first two digits of a GSTIN are the state. No state given means a local sale.
        $customer = substr($customerGstin, 0, 2) ?: str_pad((string) ($given['customer_state'] ?? ''), 2, '0', STR_PAD_LEFT);
        if ($customer === '00') {
            $customer = $seller;
        } elseif (! isset(self::STATES[$customer])) {
            throw new InvalidArgumentException("Unknown state code: {$customer}. Use the two-digit GST code, such as 27 for Maharashtra.");
        }

        return [
            'rate' => (float) $rate,
            'code' => $given['code'] ?? $config['code'] ?? null,
            'name' => $config['name'] ?? null,
            'address' => $config['address'] ?? null,
            'gstin' => $gstin ?: null,
            'customer_gstin' => $customerGstin ?: null,
            'state' => $customer ?: null,
            'igst' => $seller !== '' && $customer !== $seller,
        ];
    }

    /** Adds GST on top, for prices that do not include it. */
    public static function add(int $paise, float $rate): int
    {
        return $paise + (int) round($paise * $rate / 100);
    }

    /**
     * Splits an amount that includes GST.
     *
     * @return array{taxable: int, cgst: int, sgst: int, igst: int}
     */
    public static function split(int $paise, array $tax): array
    {
        $taxable = (int) round($paise * 100 / (100 + $tax['rate']));
        $total = $paise - $taxable;
        $half = intdiv($total, 2);

        return $tax['igst']
            ? ['taxable' => $taxable, 'cgst' => 0, 'sgst' => 0, 'igst' => $total]
            : ['taxable' => $taxable, 'cgst' => $half, 'sgst' => $total - $half, 'igst' => 0];
    }

    /** Checks the format only, not whether the number is registered. */
    public static function validGstin(string $gstin): bool
    {
        return (bool) preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin) && isset(self::STATES[substr($gstin, 0, 2)]);
    }
}
