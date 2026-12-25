<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\UseCases\Exceptions\AccountsException;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Which months of the books are closed. A closed month takes no entry dated in it. */
final class Periods
{
    public function isClosed(DateTimeInterface $day): bool
    {
        return AccountingPeriod::query()
            ->whereDate('month', self::monthOf($day)->toDateString())
            ->whereNotNull('closed_at')
            ->exists();
    }

    public function ensureOpen(DateTimeInterface $day, string $field = 'entered_on'): void
    {
        if ($this->isClosed($day)) {
            throw AccountsException::monthClosed(self::label($day), $field);
        }
    }

    public function find(DateTimeInterface $month): ?AccountingPeriod
    {
        return AccountingPeriod::query()->whereDate('month', self::monthOf($month)->toDateString())->first();
    }

    /** The latest closed month, if any. */
    public function lastClosed(): ?AccountingPeriod
    {
        return AccountingPeriod::query()->whereNotNull('closed_at')->orderByDesc('month')->first();
    }

    public static function monthOf(DateTimeInterface $day): CarbonImmutable
    {
        return CarbonImmutable::instance($day)->startOfMonth()->startOfDay();
    }

    public static function label(DateTimeInterface $day): string
    {
        return CarbonImmutable::instance($day)->format('F Y');
    }

    /** "2025-03" from a page or a URL; anything else is no month. */
    public static function parse(?string $month): ?CarbonImmutable
    {
        if ($month === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $month)?->startOfMonth();
    }
}
