<?php

namespace App\Services;

use RuntimeException;

/** A user-presentable business-rule failure (safe to show to the customer/admin). */
class OrderException extends RuntimeException
{
    /** @param  int|null  $orderId  the order that must be dealt with first; staff see a button to it */
    public function __construct(string $message = '', public readonly ?int $orderId = null)
    {
        parent::__construct($message);
    }
}
