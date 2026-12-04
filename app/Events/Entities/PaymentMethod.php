<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** How a buyer paid: to a seller (cash, transfer) or online through the payment gateway. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Other = 'other';
    /** Paid by the buyer through the payment gateway. */
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::BankTransfer => 'Bank transfer',
            self::Other => 'Other',
            self::Online => 'Online',
        };
    }
}
