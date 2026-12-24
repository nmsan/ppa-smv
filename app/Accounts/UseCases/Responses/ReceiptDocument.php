<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Responses;

/** The official receipt given to whoever paid: number, date, from whom, what for, and the amount in figures and words. */
final readonly class ReceiptDocument
{
    /** @param  list<array{what: string, amount_cents: int}>  $lines */
    public function __construct(
        public string $number,
        public string $date,
        public string $receivedFrom,
        public string $description,
        public array $lines,
        public int $totalCents,
        public string $amountInWords,
        public string $receivedInto,
        public ?string $reference,
        public ?string $paperReceiptNumber,
        public string $issuedBy,
        public bool $reversed,
    ) {}
}
