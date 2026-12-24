<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\Events\Entities\ExpenseCategory;
use App\Events\Entities\Models\EventExpense;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Money paid out of a bank or cash account. An event bill is always an event
 * expense (accounts-plan, section 2): a line spent for an event is saved as
 * that event's expense too, verified by the treasurer, with the same bill, so
 * the event statement and the books never disagree and nothing is entered twice.
 */
final readonly class RecordPaymentInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private Ledger $ledger,
        private ReceiptStore $receipts,
    ) {}

    public function execute(User $user, PaymentRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $money = $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');
        $evidence = $request->evidence === null ? null : $this->receipts->store($request->evidence, 'accounts/evidence');
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($user, $request, $money, $evidence, $now): JournalEntry {
            $lines = [];
            $total = 0;
            foreach ($request->lines as $line) {
                $account = $this->resolve->account((string) $line['account_id'], [AccountGroup::Expenditure, AccountGroup::WeOwe, AccountGroup::OwedToUs]);
                $cents = $this->resolve->cents($line['amount'] ?? null);
                $fund = $this->resolve->fund($account, $line['fund_id'] ?? null, $line['event_id'] ?? null);
                $memo = $line['memo'] ?? null;

                $expense = null;
                if ($fund?->kind === FundKind::Event && $account->group === AccountGroup::Expenditure) {
                    $expense = new EventExpense([
                        'event_id' => $fund->event_id,
                        'category' => $account->expense_category ?? ExpenseCategory::Other,
                        'payee' => $request->counterparty,
                        'description' => $memo ?? $request->description,
                        'amount_cents' => $cents,
                        'spent_on' => $request->enteredOn(),
                        'receipt_path' => $evidence,
                        'entered_by' => $user->id,
                    ]);
                    $expense->verify($user, $now);
                    $expense->save();
                }

                $lines[] = DraftLine::debit($account, $cents, $fund, $memo, $expense);
                $total += $cents;
            }

            return $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Payment,
                enteredOn: $request->enteredOn(),
                description: $request->description,
                lines: [...$lines, DraftLine::credit($money, $total)],
                counterparty: $request->counterparty,
                reference: $request->reference,
                chequeNumber: $request->chequeNumber,
                evidencePath: $evidence,
                noEvidenceReason: $request->noEvidenceReason,
            ));
        });
    }
}
