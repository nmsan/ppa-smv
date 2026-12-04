<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Exceptions;

final class PaymentException extends ClientAwareException
{
    public static function unavailable(): self
    {
        return new self('Online payment is not available yet. Please contact the committee to buy tickets.');
    }

    /** Deliberately says nothing about what was wrong. */
    public static function unverified(): self
    {
        return self::forbidden('The payment could not be verified.');
    }

    public static function amountMismatch(): self
    {
        return self::forbidden('The amount paid does not match the order. The committee will contact you.');
    }

    public static function unknownPayment(): self
    {
        return self::notFound('Payment not found. It may have expired; please start again.');
    }
}
