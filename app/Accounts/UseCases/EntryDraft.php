<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use Carbon\CarbonImmutable;

/** An entry as a form or another module describes it, before the Ledger checks, numbers and saves it. */
final readonly class EntryDraft
{
    /** @param  list<DraftLine>  $lines */
    public function __construct(
        public EntryKind $kind,
        public CarbonImmutable $enteredOn,
        public string $description,
        public array $lines,
        public ?string $counterparty = null,
        public ?string $reference = null,
        public ?string $chequeNumber = null,
        public ?string $paperReceiptNumber = null,
        public ?string $evidencePath = null,
        public ?string $noEvidenceReason = null,
        public ?string $reversesId = null,
    ) {}
}
