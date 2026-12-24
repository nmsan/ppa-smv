<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\FundTransferRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Moves a balance from one fund to another. No money moves, so it never shows
 * in receipts and payments. Closing an event is this: its surplus moved to
 * the general fund (or its deficit covered from it), then the fund closed.
 */
final readonly class RecordFundTransferInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger, private Books $books) {}

    public function execute(User $user, FundTransferRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $from = $this->resolve->findFund($request->fromFundId);
        $to = $this->resolve->findFund($request->toFundId);
        if ($from->is($to)) {
            throw AccountsException::sameFund();
        }
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::lineNeedsAmount();
        }
        $balances = LedgerAccount::byCode('fund-balances');

        return DB::transaction(function () use ($user, $request, $from, $to, $cents, $balances): JournalEntry {
            $entry = $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::FundTransfer,
                enteredOn: $request->enteredOn(),
                description: "{$from->name} to {$to->name}: {$request->reason}",
                lines: [DraftLine::debit($balances, $cents, $from), DraftLine::credit($balances, $cents, $to)],
            ));

            if ($request->closeFromFund) {
                if ($this->books->fundBalance($from) !== 0) {
                    throw AccountsException::fundNotEmpty($from->name);
                }
                $from->close($user, CarbonImmutable::now());
                $from->save();
            }

            return $entry;
        });
    }
}
