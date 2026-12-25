<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Import;

use Carbon\CarbonImmutable;
use DateTimeImmutable;

/** Dates and amounts as a spreadsheet or a bank writes them. */
final class SheetValues
{
    public static function date(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{5}(\.\d+)?$/', $value) === 1) {
            // Excel counts days from 30 December 1899.
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->startOfDay();
        }
        $value = preg_replace('/\s+\d{1,2}:\d{2}(:\d{2})?.*$/', '', $value) ?? $value;
        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!Y/m/d', '!d/m/y', '!d-m-y', '!d-M-Y', '!d M Y', '!d-M-y', '!d M y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return CarbonImmutable::instance($date)->startOfDay();
            }
        }

        return null;
    }

    /** "1,250.00", "(500.00)", "-500", "500.00 DR", "Rs. 75" to signed cents; blank or a dash is null. */
    public static function cents(string $value): ?int
    {
        $value = strtoupper(trim($value));
        if ($value === '' || $value === '-') {
            return null;
        }
        $negative = str_starts_with($value, '(') || str_starts_with($value, '-') || str_ends_with($value, 'DR');
        $number = preg_replace('/[^0-9.]/', '', $value) ?? '';
        if ($number === '' || ! is_numeric($number)) {
            return null;
        }
        $cents = (int) round((float) $number * 100);

        return $negative ? -$cents : $cents;
    }
}
