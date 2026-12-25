<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\UseCases\Requests\ReceiptRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Money received into a bank or cash account, split by what it was for: income, a loan, an advance coming back. */
final readonly class RecordReceiptInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger) {}

    public function execute(User $user, ReceiptRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $money = $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');

        return DB::transaction(function () use ($user, $request, $money): JournalEntry {
            $lines = [];
            $total = 0;
            foreach ($request->lines as $line) {
                $account = $this->resolve->account((string) $line['account_id'], [AccountGroup::Income, AccountGroup::WeOwe, AccountGroup::OwedToUs], ['loans-received']);
                $cents = $this->resolve->cents($line['amount'] ?? null);
                $lines[] = DraftLine::credit($account, $cents, $this->resolve->fund($account, $line['fund_id'] ?? null, $line['event_id'] ?? null), $line['memo'] ?? null,
                    $account->code === Loan::accountCode() ? $this->loanFrom($user, $request, $line['memo'] ?? null) : null);
                $total += $cents;
            }

            return $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Receipt,
                enteredOn: $request->enteredOn(),
                description: $request->description,
                lines: [DraftLine::debit($money, $total), ...$lines],
                counterparty: $request->counterparty,
                reference: $request->reference,
                paperReceiptNumber: $request->paperReceiptNumber,
            ));
        });
    }

    /** Part of a deposit that was lent (a donation and a loan in one transfer) is a loan from whoever paid it in. */
    private function loanFrom(User $user, ReceiptRequest $request, ?string $memo): Loan
    {
        return Loan::query()->create([
            'lender' => $request->counterparty,
            'received_on' => $request->enteredOn()->toDateString(),
            'terms' => $memo === null || trim($memo) === '' ? null : trim($memo),
            'recorded_by' => $user->id,
        ]);
    }
}
