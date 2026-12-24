<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

/**
 * The groups of the chart of accounts. Money, what is owed to us and what
 * we spend are debit accounts; what we owe, funds and income are credit
 * accounts. A line's sign says which side it is on: positive is a debit.
 */
enum AccountGroup: string
{
    case Money = 'money';
    case OwedToUs = 'owed_to_us';
    case WeOwe = 'we_owe';
    case Funds = 'funds';
    case Income = 'income';
    case Expenditure = 'expenditure';

    public function label(): string
    {
        return match ($this) {
            self::Money => 'Money',
            self::OwedToUs => 'Owed to us',
            self::WeOwe => 'We owe',
            self::Funds => 'Funds',
            self::Income => 'Income',
            self::Expenditure => 'Expenditure',
        };
    }

    /** Lines in these groups say whose money it is; the others (money, debts) belong to no one fund. */
    public function needsFund(): bool
    {
        return in_array($this, [self::Funds, self::Income, self::Expenditure], true);
    }

    public function isDebitNormal(): bool
    {
        return in_array($this, [self::Money, self::OwedToUs, self::Expenditure], true);
    }
}
