<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\DisposalRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Equipment the association no longer has. Taken off the balance sheet at
 * what it cost; what it was sold for comes in, and the difference is a loss
 * (Other expenses) or a gain (Other income) in the general fund.
 */
final readonly class DisposeEquipmentInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger, private OwnBalances $balances) {}

    public function execute(User $user, string $itemId, DisposalRequest $request): ?JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $item = EquipmentItem::query()->find($itemId) ?? throw AccountsException::equipmentNotFound();
        $proceeds = $request->proceedsCents();
        $money = $proceeds > 0 ? $this->resolve->moneyAccount((string) $request->moneyAccountId, 'money_account_id') : null;

        return DB::transaction(function () use ($user, $item, $request, $proceeds, $money): ?JournalEntry {
            $item = EquipmentItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($item->isDisposed()) {
                throw AccountsException::alreadyDisposed();
            }
            $book = $item->on_books ? max(0, $this->balances->of($item)) : 0;
            $how = DisposalRequest::HOW[$request->how];
            $note = $how.($proceeds > 0 ? ' for '.Money::fromCents($proceeds)->format() : '').($request->note === null ? '' : ": {$request->note}");

            $lines = [];
            if ($money !== null) {
                $lines[] = DraftLine::debit($money, $proceeds);
            }
            if ($book > 0) {
                $lines[] = DraftLine::credit(LedgerAccount::byCode(EquipmentItem::accountCode()), $book, null, null, $item);
            }
            $difference = $proceeds - $book;
            if ($difference > 0) {
                $lines[] = DraftLine::credit(LedgerAccount::byCode('other-income'), $difference, Fund::general(), $book > 0 ? 'More than it cost' : null);
            } elseif ($difference < 0) {
                $lines[] = DraftLine::debit(LedgerAccount::byCode('other-expenses'), -$difference, Fund::general(), 'Equipment disposed of');
            }

            $entry = $lines === [] ? null : $this->ledger->post($user, new EntryDraft(
                kind: $proceeds > 0 ? EntryKind::Receipt : EntryKind::Adjustment,
                enteredOn: $request->disposedOn(),
                description: "{$item->name}: {$note}",
                lines: $lines,
            ));
            $item->update(['disposed_on' => $request->disposedOn()->toDateString(), 'disposal_note' => $note]);

            return $entry;
        });
    }
}
