<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\BankReconciliation;
use App\Accounts\UseCases\Concerns\FindsBank;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ReconciliationRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/**
 * The treasurer's reconciliation statement for a month: only once every
 * statement line is in the books and what is left over is explained by
 * cheques not yet presented and deposits not yet credited.
 */
final readonly class PrepareReconciliationInteractor
{
    use FindsBank;

    public function __construct(private AccountsAccess $access, private BankReconciliations $reconciliations, private Books $books, private Periods $periods) {}

    public function execute(User $user, string $accountId, CarbonImmutable $month, ReconciliationRequest $request): BankReconciliation
    {
        $this->access->ensureCanKeepBooks($user);
        $bank = $this->bank($accountId);
        $opening = $this->books->opening() ?? throw AccountsException::needsOpening();
        $month = Periods::monthOf($month);
        if ($month->endOfMonth()->greaterThan(CarbonImmutable::now()->endOfDay())) {
            throw AccountsException::monthNotEnded(Periods::label($month));
        }
        if ($month->lessThan(Periods::monthOf($opening->entered_on))) {
            throw AccountsException::monthBeforeBooks();
        }
        if ($this->periods->isClosed($month)) {
            throw AccountsException::monthAlreadyClosed(Periods::label($month));
        }

        $figures = $this->reconciliations->figures($bank, $month, $request->cents());
        if ($figures['statement_not_in_books'] > 0) {
            throw AccountsException::statementLinesNotInBooks($figures['statement_not_in_books']);
        }
        if ($figures['difference_cents'] !== 0) {
            throw AccountsException::reconciliationDiffers(Money::fromCents(abs($figures['difference_cents']))->format());
        }

        return BankReconciliation::query()->create([
            'ledger_account_id' => $bank->id,
            'month' => $month->toDateString(),
            'statement_balance_cents' => $figures['statement_balance_cents'],
            'book_balance_cents' => $figures['book_balance_cents'],
            'not_presented_cents' => $figures['not_presented_cents'],
            'not_credited_cents' => $figures['not_credited_cents'],
            'items' => ['not_presented' => $figures['not_presented'], 'not_credited' => $figures['not_credited']],
            'prepared_by' => $user->id,
        ]);
    }
}
