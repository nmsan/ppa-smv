<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

/** "Rupees twenty-five thousand and cents fifty only", as written on a receipt so the figure can't be altered. */
final class RupeesInWords
{
    private const ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
        'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    public static function of(int $cents): string
    {
        $rupees = intdiv($cents, 100);
        $words = 'Rupees '.($rupees === 0 ? 'zero' : self::words($rupees));
        if ($cents % 100 !== 0) {
            $words .= ' and cents '.self::words($cents % 100);
        }

        return $words.' only';
    }

    private static function words(int $n): string
    {
        $parts = [];
        foreach ([[1_000_000_000, 'billion'], [1_000_000, 'million'], [1_000, 'thousand'], [100, 'hundred']] as [$size, $name]) {
            if ($n >= $size) {
                $parts[] = self::words(intdiv($n, $size)).' '.$name;
                $n %= $size;
            }
        }
        if ($n > 0) {
            $parts[] = $n < 20 ? self::ONES[$n] : self::TENS[intdiv($n, 10)].($n % 10 > 0 ? '-'.self::ONES[$n % 10] : '');
        }

        return implode(' ', $parts);
    }
}
