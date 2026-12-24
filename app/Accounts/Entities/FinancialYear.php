<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

use DateTimeInterface;

/**
 * The association's financial year, named by the year it starts in. It starts
 * in the month set in config/accounts.php (January until the committee
 * decides otherwise), so with April a date in March 2026 is in 2025.
 */
final readonly class FinancialYear
{
    private function __construct(public int $startYear, public int $startMonth) {}

    public static function containing(DateTimeInterface $date, int $startMonth): self
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        return new self($month >= $startMonth ? $year : $year - 1, $startMonth);
    }

    public function label(): string
    {
        return $this->startMonth === 1 ? (string) $this->startYear : $this->startYear.'/'.substr((string) ($this->startYear + 1), 2);
    }
}
