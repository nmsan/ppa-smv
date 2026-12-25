<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Import;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use Carbon\CarbonImmutable;

/** One entry the mapping file asks for, checked and ready to post. */
final readonly class PlannedEntry
{
    /**
     * @param  list<array{line: int, account: LedgerAccount, cents: int, fund: ?Fund, eventName: ?string, party: ?string, memo: ?string}>  $lines  cents signed as the money moved
     */
    public function __construct(
        public string $ref,
        public int $line,
        public CarbonImmutable $date,
        public EntryKind $kind,
        public LedgerAccount $moneyAccount,
        public int $banked,
        public array $lines,
        public string $description,
        public ?string $counterparty,
        public ?string $cheque,
        public ?string $reverses,
    ) {}
}
