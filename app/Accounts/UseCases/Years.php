<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\FinancialYear;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/** The association's financial years, as the committee set them (config/accounts.php), from the one the books opened in. */
final readonly class Years
{
    public function __construct(private Books $books) {}

    public function of(DateTimeInterface $date): FinancialYear
    {
        return FinancialYear::containing($date, self::startMonth());
    }

    public function current(): FinancialYear
    {
        return $this->of(CarbonImmutable::now());
    }

    public function starting(int $startYear): FinancialYear
    {
        return FinancialYear::startingIn($startYear, self::startMonth());
    }

    /** The year asked for, or the latest year that has ended once the books cover one, else this year. */
    public function chosen(?int $startYear): FinancialYear
    {
        if ($startYear !== null) {
            return $this->starting($startYear);
        }
        $last = $this->current()->previous();
        $first = $this->first();

        return $first !== null && $last->startYear >= $first->startYear ? $last : $this->current();
    }

    public function first(): ?FinancialYear
    {
        $opening = $this->books->opening();

        return $opening === null ? null : $this->of($opening->entered_on);
    }

    /** @return list<FinancialYear> newest first, from this year back to the one the books opened in */
    public function all(): array
    {
        $first = $this->first();
        if ($first === null) {
            return [];
        }
        $years = [];
        for ($y = $this->current(); $y->startYear >= $first->startYear; $y = $y->previous()) {
            $years[] = $y;
        }

        return $years;
    }

    /** @return list<array{value: int, label: string}> */
    public function choices(): array
    {
        return array_map(fn (FinancialYear $y) => ['value' => $y->startYear, 'label' => $y->label()], $this->all());
    }

    public static function startMonth(): int
    {
        return (int) config('accounts.financial_year_starts', 1);
    }
}
