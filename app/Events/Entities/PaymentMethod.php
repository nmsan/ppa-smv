<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** How a buyer paid. An online gateway is added later, when one is chosen. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::BankTransfer => 'Bank transfer',
            self::Other => 'Other',
        };
    }
}
