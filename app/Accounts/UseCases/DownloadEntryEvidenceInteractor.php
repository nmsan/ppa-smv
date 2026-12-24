<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\IAM\Entities\Models\User;

/** The bill or receipt behind a payment, handed out only to those who see the books. */
final readonly class DownloadEntryEvidenceInteractor
{
    public function __construct(private AccountsAccess $access, private ReceiptStore $receipts) {}

    public function execute(User $user, string $entryId): DownloadFile
    {
        $this->access->ensureCanSeeBooks($user);
        $entry = JournalEntry::query()->find($entryId) ?? throw AccountsException::entryNotFound();
        if ($entry->evidence_path === null) {
            throw AccountsException::noEvidence();
        }
        $extension = pathinfo($entry->evidence_path, PATHINFO_EXTENSION) ?: 'bin';

        return new DownloadFile("{$entry->number}-bill.{$extension}", $this->receipts->mimeType($entry->evidence_path), $this->receipts->read($entry->evidence_path));
    }
}
