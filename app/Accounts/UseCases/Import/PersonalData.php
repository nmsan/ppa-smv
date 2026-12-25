<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Import;

/**
 * The sheet's descriptions carry what the bank printed: NIC numbers, phone
 * numbers and account numbers beside people's names. Only names and purpose
 * come into the books (CLAUDE.md: a NIC never reaches a page or a log).
 */
final class PersonalData
{
    private const PATTERNS = [
        '/\b\d{9}\s?[VvXx]\b/',          // an old NIC: nine digits and V or X
        '/\+?\d[\d\s-]{8,}\d/',          // a new NIC, a phone or an account number: nine or more digits, maybe spaced
    ];

    public static function scrub(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $clean = (string) preg_replace(self::PATTERNS, '', $text);
        // Tidy what the number leaves behind: "Anoma Perera - " becomes "Anoma Perera".
        $clean = (string) preg_replace(['/\s{2,}/', '/\s*[-–:,\/]\s*$/', '/^\s*[-–:,\/]\s*/', '/\(\s*\)/'], [' ', '', '', ''], $clean);
        $clean = trim($clean);

        return $clean === '' ? null : $clean;
    }

    public static function found(?string $text): bool
    {
        if ($text === null) {
            return false;
        }
        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
