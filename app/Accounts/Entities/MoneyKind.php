<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

/** Where money sits: a bank account, someone's cash, or the online payment provider before it pays out. */
enum MoneyKind: string
{
    case Bank = 'bank';
    case Cash = 'cash';
    case Provider = 'provider';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Bank account',
            self::Cash => 'Cash',
            self::Provider => 'Payment provider',
        };
    }
}
