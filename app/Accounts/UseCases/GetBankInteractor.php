<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\Entities\Models\BankStatement;
use App\Accounts\Entities\Models\BankStatementLine;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Concerns\FindsBank;
use App\Accounts\UseCases\Requests\MonthRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A bank account's month against its statement: the statement lines, what
 * is still unmatched on either side, suggested groups, and the month-end
 * reconciliation. Without a month it shows last month, the one usually reconciled.
 */
final readonly class GetBankInteractor
{
    use FindsBank;

    public function __construct(
        private AccountsAccess $access,
        private Books $books,
        private BankMatcher $matcher,
        private BankReconciliations $reconciliations,
        private Periods $periods,
    ) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $accountId, MonthRequest $request): array
    {
        $this->access->ensureCanSeeBooks($user);
        $bank = $this->bank($accountId);
        $opening = $this->books->opening();
        $first = $opening === null ? CarbonImmutable::now()->startOfMonth() : Periods::monthOf($opening->entered_on);
        $month = $request->month === null ? CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth() : $request->start();
        $month = $month->lessThan($first) ? $first : $month;
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();

        $statementRow = fn (BankStatementLine $s) => [
            'id' => $s->id,
            'date' => $s->line_on->toDateString(),
            'description' => $s->description,
            'reference' => $s->reference,
            'amount_cents' => $s->amount_cents,
            'balance_cents' => $s->balance_cents,
            'match_id' => $s->bank_match_id,
        ];
        $bookRow = fn (JournalLine $j) => [
            'id' => $j->id,
            'entry_id' => $j->journal_entry_id,
            'number' => $j->entry->number,
            'date' => $j->entry->entered_on->toDateString(),
            'description' => $j->entry->counterparty === null ? $j->entry->description : $j->entry->counterparty.': '.$j->entry->description,
            'reference' => $j->entry->cheque_number ?? $j->entry->reference,
            'amount_cents' => $j->amount_cents,
        ];

        // The books' side shows a few days past the month end, where a deposit made on the 31st may be credited.
        $unmatchedStatement = $this->matcher->unmatchedStatementLines($bank, $end);
        $unmatchedBooks = $this->matcher->unmatchedBookLines($bank, $end->addDays(BankMatcher::DAYS));

        $matches = BankMatch::query()->where('ledger_account_id', $bank->id)
            ->where(fn (Builder $q) => $q
                ->whereHas('statementLines', fn (Builder $s) => $s->whereDate('line_on', '>=', $start->toDateString())->whereDate('line_on', '<=', $end->toDateString()))
                ->orWhereHas('bookLines.entry', fn (Builder $e) => $e->whereDate('entered_on', '>=', $start->toDateString())->whereDate('entered_on', '<=', $end->toDateString())))
            ->with(['statementLines', 'bookLines.entry', 'matcher:id,name'])
            ->latest()->get()
            ->map(fn (BankMatch $m) => [
                'id' => $m->id,
                'kind' => $m->kind,
                'matched_by' => $m->matcher?->name,
                'statement' => $m->statementLines->sortBy('line_on')->map($statementRow)->values()->all(),
                'books' => $m->bookLines->map($bookRow)->values()->all(),
            ])->values()->all();

        $latest = $this->reconciliations->latest($bank, $start);
        $months = [];
        for ($m = $first; $m->lessThanOrEqualTo(CarbonImmutable::now()); $m = $m->addMonthNoOverflow()) {
            $months[] = ['value' => $m->format('Y-m'), 'label' => Periods::label($m)];
        }

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user), 'sign_off' => $this->access->canSignOff($user)],
            'account' => ['id' => $bank->id, 'name' => $bank->name, 'balance_cents' => $this->books->balance($bank)],
            'banks' => LedgerAccount::query()->where('kind', MoneyKind::Bank)->where('active', true)->orderBy('position')->get(['id', 'name'])->toArray(),
            'month' => ['value' => $start->format('Y-m'), 'label' => Periods::label($start), 'closed' => $this->periods->isClosed($start), 'ended' => $end->lessThanOrEqualTo(CarbonImmutable::now()->startOfDay())],
            'months' => array_reverse($months),
            'statements' => BankStatement::query()->where('ledger_account_id', $bank->id)->with('uploader:id,name')->latest()->limit(5)->get()
                ->map(fn (BankStatement $s) => [
                    'id' => $s->id,
                    'file_name' => $s->file_name,
                    'first_on' => $s->first_on?->toDateString(),
                    'last_on' => $s->last_on?->toDateString(),
                    'lines_added' => $s->lines_added,
                    'uploaded_by' => $s->uploader?->name,
                    'uploaded_at' => $s->created_at->toIso8601String(),
                ])->values()->all(),
            'statement_lines' => BankStatementLine::query()->where('ledger_account_id', $bank->id)
                ->whereDate('line_on', '>=', $start->toDateString())->whereDate('line_on', '<=', $end->toDateString())
                ->orderBy('line_on')->orderBy('created_at')->orderBy('position')->get()->map($statementRow)->values()->all(),
            'unmatched_statement' => $unmatchedStatement->map($statementRow)->values()->all(),
            'unmatched_books' => $unmatchedBooks->map($bookRow)->values()->all(),
            'suggestions' => $this->matcher->suggestions($unmatchedStatement, $unmatchedBooks),
            'matches' => $matches,
            'reconciliation' => $this->reconciliations->figures($bank, $start),
            'prepared' => $latest === null ? null : [
                'id' => $latest->id,
                'statement_balance_cents' => $latest->statement_balance_cents,
                'book_balance_cents' => $latest->book_balance_cents,
                'prepared_by' => $latest->preparer?->name,
                'prepared_by_me' => $latest->prepared_by === $user->id,
                'prepared_at' => $latest->created_at->toIso8601String(),
                'signed_off_by' => $latest->signer?->name,
                'signed_off_at' => $latest->signed_off_at?->toIso8601String(),
                'current' => $this->reconciliations->isCurrent($bank, $start),
            ],
        ];
    }
}
