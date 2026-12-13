<?php

namespace App\Services\Treasury;

use RuntimeException;

/** A message safe to display to a treasury operator. */
class TreasuryPaymentException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $uncertain = false)
    {
        parent::__construct($message);
    }
}
