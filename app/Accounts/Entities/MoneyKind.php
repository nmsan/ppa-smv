<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

/** Where money sits: a bank account, someone's cash, the online payment provider before it pays out, or not yet known. */
enum MoneyKind: string
{
    case Bank = 'bank';
    case Cash = 'cash';
    case Provider = 'provider';
    /** Recorded elsewhere before the books took it in, place unknown until the treasurer moves it. */
    case Unplaced = 'unplaced';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Bank account',
            self::Cash => 'Cash',
            self::Provider => 'Payment provider',
            self::Unplaced => 'Not yet placed',
        };
    }
}
