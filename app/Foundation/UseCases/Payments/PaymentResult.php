<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Payments;

use App\Foundation\Entities\Money;

/** A payment result the gateway has vouched for (signature or look-up checked). */
final readonly class PaymentResult
{
    public function __construct(
        public string $orderId,
        public string $reference,
        public PaymentOutcome $outcome,
        public Money $amount,
    ) {}
}
