<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use Carbon\CarbonImmutable;

/** One line of a bank statement as read from the bank's file, signed from our side: positive is money in. */
final readonly class StatementRow
{
    public function __construct(
        public CarbonImmutable $on,
        public string $description,
        public int $amountCents,
        public ?string $reference = null,
        public ?int $balanceCents = null,
    ) {}
}
