<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Payments;

/** What the gateway says happened to a payment. */
enum PaymentOutcome: string
{
    case Paid = 'paid';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
}
