<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests\Concerns;

/**
 * Accepts phone numbers and NICs the way people type them: "077 123 4567",
 * "077-123-4567", "+94 77 123 4567", "1998 1234 5678". They are tidied before
 * validation, so only genuinely wrong values are refused.
 */
trait NormalisesContactInput
{
    /**
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $phones
     * @param  list<string>  $nics
     * @return array<string, mixed>
     */
    protected static function normaliseContactInput(array $properties, array $phones, array $nics = ['nic']): array
    {
        foreach ($phones as $key) {
            $value = $properties[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $digits = (string) preg_replace('/[^\d+]/', '', $value);
                if (preg_match('/^\+?94(\d{9})$/', $digits, $m)) {
                    $digits = '0'.$m[1];           // Sri Lankan number written with +94
                } elseif (preg_match('/^\d{9}$/', $digits)) {
                    $digits = '0'.$digits;         // leading 0 left off
                }
                $properties[$key] = $digits;
            }
        }

        foreach ($nics as $key) {
            $value = $properties[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $nic = strtoupper((string) preg_replace('/[\s-]/', '', $value));
                // A new 12-digit NIC with an old-style V/X added by habit.
                $properties[$key] = preg_match('/^(\d{12})[VX]$/', $nic, $m) ? $m[1] : $nic;
            }
        }

        // Blank fields mean "not given", as Laravel does for form requests.
        return array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $properties);
    }
}
