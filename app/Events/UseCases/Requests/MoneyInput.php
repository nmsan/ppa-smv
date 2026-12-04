<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Foundation\Entities\Money;

/** An amount as people type it: "150,000", "Rs. 7500", "2,450.50". */
final class MoneyInput
{
    public const PATTERN = '/^\s*(LKR|Rs\.?)?\s*\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*$/i';

    public static function parse(string $typed): Money
    {
        preg_match('/\d[\d,]*(\.\d{1,2})?/', $typed, $m);

        return Money::fromCents((int) round(((float) str_replace(',', '', $m[0] ?? '0')) * 100));
    }
}
