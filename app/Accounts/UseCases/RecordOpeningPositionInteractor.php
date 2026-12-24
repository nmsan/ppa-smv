<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\IAM\Entities\Models\User;

/**
 * The position the books start from, as one entry: money held, what is owed
 * to and by the association, and each restricted fund's balance. What is left
 * over is the general fund. Nothing can be entered before it, and the finance
 * reviewer signs it off.
 */
final readonly class RecordOpeningPositionInteractor
{
    public function __construct(private AccountsAccess $access, private Ledger $ledger) {}

    public function execute(User $user, OpeningPositionRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);

        $lines = [];
        $total = 0;
        foreach ($request->balances as $row) {
            $cents = OpeningPositionRequest::cents($row['amount'] ?? null);
            if ($cents === 0) {
                continue;
            }
            $account = LedgerAccount::query()->find($row['account_id']) ?? throw AccountsException::accountNotFound();
            if (! in_array($account->group, [AccountGroup::Money, AccountGroup::OwedToUs, AccountGroup::WeOwe], true)) {
                throw AccountsException::accountNotAllowedHere($account->name);
            }
            $signed = $account->group === AccountGroup::WeOwe ? -$cents : $cents;
            $lines[] = new DraftLine($account, $signed);
            $total += $signed;
        }

        $balances = LedgerAccount::byCode('fund-balances');
        foreach ($request->funds as $row) {
            $cents = OpeningPositionRequest::cents($row['amount'] ?? null);
            if ($cents === 0) {
                continue;
            }
            $fund = Fund::query()->find($row['fund_id']) ?? throw AccountsException::fundNotFound();
            if ($fund->kind !== FundKind::Restricted) {
                throw AccountsException::openingFundsAreRestricted();
            }
            $lines[] = DraftLine::credit($balances, $cents, $fund);
            $total -= $cents;
        }

        if ($total !== 0) {
            $lines[] = new DraftLine($balances, -$total, Fund::general(), 'What is left is the general fund');
        }

        return $this->ledger->post($user, new EntryDraft(
            kind: EntryKind::Opening,
            enteredOn: $request->opensOn(),
            description: 'Opening position on '.$request->opensOn()->format('j F Y'),
            lines: $lines,
        ));
    }
}
