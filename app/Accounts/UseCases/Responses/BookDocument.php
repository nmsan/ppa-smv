<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Responses;

/**
 * A page of the books as the treasurer's sheet laid it out: balance brought
 * down, the month's lines with a running balance, balance carried down.
 * Used for a money account's cash book and for an event's fund. Amounts in cents.
 */
final readonly class BookDocument
{
    /** @param  list<array{date: string, number: string, description: string, in_cents: int, out_cents: int, balance_cents: int}>  $rows */
    public function __construct(
        public string $title,
        public string $subtitle,
        public string $inLabel,
        public string $outLabel,
        public int $broughtDownCents,
        public array $rows,
        public int $totalInCents,
        public int $totalOutCents,
        public int $carriedDownCents,
        public string $preparedBy,
        public string $preparedAt,
    ) {}
}
