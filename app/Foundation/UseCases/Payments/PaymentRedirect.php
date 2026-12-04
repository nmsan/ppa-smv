<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Payments;

/** Where to send the payer to pay, and the gateway's reference for the payment. */
final readonly class PaymentRedirect
{
    public function __construct(
        public string $url,
        public string $reference,
    ) {}
}
