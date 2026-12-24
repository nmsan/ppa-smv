<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

/**
 * What a journal entry is, and so which number series it takes: receipts
 * (R), payment vouchers (V) and everything else as journals (J).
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
