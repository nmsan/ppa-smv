<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ReverseEntryRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** Corrects a mistake the only way the books allow: a reversal dated today, which cancels the entry and keeps its history. */
final readonly class ReverseJournalEntryInteractor
{
    public function __construct(private AccountsAccess $access, private Ledger $ledger) {}

    public function execute(User $user, string $entryId, ReverseEntryRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $entry = JournalEntry::query()->find($entryId) ?? throw AccountsException::entryNotFound();
        if ($entry->kind === EntryKind::YearEnd) {
            throw AccountsException::yearEndOnItsOwnPage();
        }

        return $this->ledger->reverse($user, $entry, $request->reason, CarbonImmutable::now());
    }
}
