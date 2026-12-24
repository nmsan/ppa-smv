<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\Accounts\UseCases\Responses\ReceiptDocument;
use App\IAM\Entities\Models\User;

/** The official receipt for money received, to print or send to whoever paid. A reversed receipt is marked cancelled. */
final readonly class ExportReceiptPdfInteractor
{
    public function __construct(private AccountsAccess $access, private AccountsPdfRenderer $renderer) {}

    public function execute(User $user, string $entryId): DownloadFile
    {
        $this->access->ensureCanSeeBooks($user);
        $entry = JournalEntry::query()->with(['lines.account', 'enteredBy:id,name'])->find($entryId) ?? throw AccountsException::entryNotFound();
        if ($entry->kind !== EntryKind::Receipt) {
            throw AccountsException::notAReceipt();
        }

        $into = $entry->lines->first(fn (JournalLine $l) => $l->account->isMoney());
        $parts = $entry->lines->filter(fn (JournalLine $l) => $l->amount_cents < 0)
            ->map(fn (JournalLine $l) => ['what' => $l->memo ?? $l->account->name, 'amount_cents' => -$l->amount_cents])->values()->all();
        $total = (int) array_sum(array_column($parts, 'amount_cents'));

        $document = new ReceiptDocument(
            number: $entry->number,
            date: $entry->entered_on->format('j F Y'),
            receivedFrom: (string) $entry->counterparty,
            description: $entry->description,
            lines: $parts,
            totalCents: $total,
            amountInWords: RupeesInWords::of($total),
            receivedInto: $into?->account->name ?? '',
            reference: $entry->reference,
            paperReceiptNumber: $entry->paper_receipt_number,
            issuedBy: $entry->enteredBy->name ?? $user->name,
            reversed: $entry->isReversed(),
        );

        return new DownloadFile("receipt-{$entry->number}.pdf", 'application/pdf', $this->renderer->receipt($document));
    }
}
