<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The finance reviewer's check on what the treasurer entered, starting with the opening position. Never their own entry. */
final readonly class SignOffEntryInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $entryId): JournalEntry
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        $entry = JournalEntry::query()->find($entryId) ?? throw AccountsException::entryNotFound();
        $entry->signOff($user, CarbonImmutable::now());
        $entry->save();

        return $entry;
    }
}
