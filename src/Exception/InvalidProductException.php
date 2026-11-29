<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Exception;

use ISBNLab\Onix\InvalidProductReason;
use ISBNLab\Onix\ProductError;
use Throwable;

/**
 * One product could not be read. Thrown by ProductParser, and by OnixReader when
 * ReaderOptions::$throwOnError is set; otherwise the reader reports and skips it.
 */
final class InvalidProductException extends OnixException
{
    /** Why, to act on instead of the message. Always set on exceptions this package throws. */
    public readonly ?InvalidProductReason $reason;

    public function __construct(
        string $message,
        public readonly ?ProductError $error = null,
        ?Throwable $previous = null,
        ?InvalidProductReason $reason = null,
    ) {
        $this->reason = $reason ?? $error?->reason;
        parent::__construct($message, 0, $previous);
    }
}
