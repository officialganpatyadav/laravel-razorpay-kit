<?php

namespace RazorpayKit\Enums;

enum PaymentStatus: string
{
    /** Order created, nothing paid yet. */
    case Created = 'created';
    /** The customer started paying and the bank has not answered yet. */
    case Pending = 'pending';
    /** The last attempt failed. The customer can still pay the same order. */
    case Failed = 'failed';
    /** The customer paid, but the money is not captured (or not confirmed) yet. */
    case Authorized = 'authorized';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /** True once money was captured, even if it was refunded later. */
    public function wasPaid(): bool
    {
        return in_array($this, [self::Paid, self::PartiallyRefunded, self::Refunded], true);
    }

    /** Waiting for the bank or for the money to be captured. Nothing for the customer to do. */
    public function inProgress(): bool
    {
        return $this === self::Pending || $this === self::Authorized;
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Created, self::Pending, self::Failed, self::Authorized];
    }
}
