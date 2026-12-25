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
        /** For records made elsewhere (a fee, a sale): dated in a closed month, the entry is dated today instead of being refused. */
        public bool $movesIfClosed = false,
        /** The spreadsheet import that made it, if any. */
        public ?string $importId = null,
    ) {}

    public function redatedTo(CarbonImmutable $day, string $description): self
    {
        return new self($this->kind, $day, $description, $this->lines, $this->counterparty, $this->reference, $this->chequeNumber,
            $this->paperReceiptNumber, $this->evidencePath, $this->noEvidenceReason, $this->reversesId, false, $this->importId);
    }
}
