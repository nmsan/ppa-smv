<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

/**
 * What a journal entry is, and so which number series it takes: receipts
 * (R), payment vouchers (V) and everything else as journals (J). A gift in
 * kind moves no money, so it is a journal and never in receipts and payments.
 */
enum EntryKind: string
{
    case Receipt = 'receipt';
    case Payment = 'payment';
    case Transfer = 'transfer';
    case FundTransfer = 'fund_transfer';
    case Adjustment = 'adjustment';
    case Opening = 'opening';
    case Reversal = 'reversal';
    case InKind = 'in_kind';
    case YearEnd = 'year_end';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Receipt',
            self::Payment => 'Payment',
            self::Transfer => 'Transfer',
            self::FundTransfer => 'Fund transfer',
            self::Adjustment => 'Adjustment',
            self::Opening => 'Opening position',
            self::Reversal => 'Reversal',
            self::InKind => 'Gift in kind',
            self::YearEnd => 'Year-end adjustment',
        };
    }

    public function series(): string
    {
        return match ($this) {
            self::Receipt => 'R',
            self::Payment => 'V',
            default => 'J',
        };
    }
}
