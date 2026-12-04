<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Payments;

use App\Foundation\Entities\Money;

/** What the gateway needs to take one payment, and where to send the payer afterwards. */
final readonly class PaymentRequest
{
    public function __construct(
        public string $orderId,
        public Money $amount,
        public string $description,
        public string $payerName,
        public ?string $payerEmail,
        public ?string $payerPhone,
        /** The payer comes back here, with the result, when they have paid, failed or given up. */
        public string $returnUrl,
        /** The gateway tells the server here as well, in case the payer never comes back. */
        public string $notifyUrl,
    ) {}
}
