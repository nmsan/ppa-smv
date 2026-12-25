<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Responses;

/**
 * What a check or an import of the mapping file came to: the problems found,
 * or the entries it made, the trial balance and where each bank and cash
 * account ends up, to agree to the statement before anything is kept.
 */
final readonly class ImportResult
{
    /**
     * @param  list<string>  $errors
     * @param  list<array{ref: string, number: string, date: string, kind: string, description: string, banked_cents: int}>  $entries
     * @param  list<string>  $eventsCreated
     * @param  list<array{name: string, debit_cents: int, credit_cents: int}>  $trialBalance
     * @param  list<array{name: string, cents: int}>  $balances
     */
    public function __construct(
        public bool $dryRun,
        public array $errors,
        public array $entries = [],
        public array $eventsCreated = [],
        public array $trialBalance = [],
        public array $balances = [],
        public ?string $importId = null,
        public ?string $asOf = null,
    ) {}

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'dry_run' => $this->dryRun,
            'ok' => $this->ok(),
            'errors' => $this->errors,
            'entries' => $this->entries,
            'events_created' => $this->eventsCreated,
            'trial_balance' => $this->trialBalance,
            'balances' => $this->balances,
            'as_of' => $this->asOf,
        ];
    }
}
