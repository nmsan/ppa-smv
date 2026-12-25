<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\PaymentApproval;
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
 * A payment above the approval limit waits for the finance reviewer (accounts-plan, section 3).
 */
final readonly class RecordPaymentInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private Ledger $ledger,
        private ReceiptStore $receipts,
        private Periods $periods,
    ) {}

    /** Posted at once, or, above the approval limit, kept waiting for the finance reviewer. */
    public function execute(User $user, PaymentRequest $request): JournalEntry|PaymentApproval
    {
        $this->access->ensureCanKeepBooks($user);
        $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');
        $total = 0;
        foreach ($request->lines as $line) {
            $account = $this->resolve->account((string) $line['account_id'], [AccountGroup::Expenditure, AccountGroup::WeOwe, AccountGroup::OwedToUs]);
            $this->resolve->fund($account, $line['fund_id'] ?? null, $line['event_id'] ?? null);
            $total += $this->resolve->cents($line['amount'] ?? null);
        }

        $limit = config('accounts.approval_limit');
        if ($limit !== null && $total > (int) $limit * 100) {
            $this->periods->ensureOpen($request->enteredOn());
            $evidence = $request->evidence === null ? null : $this->receipts->store($request->evidence, 'accounts/evidence');

            return PaymentApproval::query()->create([
                'payload' => [
                    'entered_on' => $request->enteredOn,
                    'money_account_id' => $request->moneyAccountId,
                    'counterparty' => $request->counterparty,
                    'description' => $request->description,
                    'lines' => $request->lines,
                    'cheque_number' => $request->chequeNumber,
                    'reference' => $request->reference,
                    'no_evidence_reason' => $request->noEvidenceReason,
                ],
                'amount_cents' => $total,
                'entered_on' => $request->enteredOn,
                'counterparty' => $request->counterparty,
                'description' => $request->description,
                'evidence_path' => $evidence,
                'requested_by' => $user->id,
            ]);
        }

        $evidence = $request->evidence === null ? null : $this->receipts->store($request->evidence, 'accounts/evidence');

        return $this->post($user, $request, $evidence);
    }

    /** Posts the payment as entered by $user; also how an approved payment reaches the books. */
    public function post(User $user, PaymentRequest $request, ?string $evidence): JournalEntry
    {
        $money = $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');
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
