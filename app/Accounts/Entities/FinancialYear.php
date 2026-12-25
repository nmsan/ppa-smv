<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

use Carbon\CarbonImmutable;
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

    public static function startingIn(int $startYear, int $startMonth): self
    {
        return new self($startYear, $startMonth);
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::create($this->startYear, $this->startMonth, 1)->startOfDay();
    }

    /** The last day of the year. */
    public function end(): CarbonImmutable
    {
        return $this->start()->addYear()->subDay();
    }

    public function previous(): self
    {
        return new self($this->startYear - 1, $this->startMonth);
    }

    public function next(): self
    {
        return new self($this->startYear + 1, $this->startMonth);
    }

    public function contains(DateTimeInterface $date): bool
    {
        $day = CarbonImmutable::instance($date)->startOfDay();

        return $day->greaterThanOrEqualTo($this->start()) && $day->lessThanOrEqualTo($this->end());
    }

    /** "Year ended 31 December 2025", as the accounts are headed. */
    public function title(): string
    {
        return 'Year ended '.$this->end()->format('j F Y');
    }
}
