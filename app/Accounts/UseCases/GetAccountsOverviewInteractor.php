<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\FinancialYear;
use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\Entities\Models\BankReconciliation;
use App\Accounts\Entities\Models\BankStatementLine;
use App\Accounts\Entities\Models\CashCount;
use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\LedgerImport;
use App\Accounts\Entities\Models\PaymentApproval;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The front page of the books: where the money is, whose it is, what is owed, the latest entries, and the forms' choices. */
final readonly class GetAccountsOverviewInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books, private Pickers $pickers, private CashHoldings $holdings, private PlatformBackfill $backfill, private Periods $periods) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $opening = $this->books->opening();

        $money = LedgerAccount::query()->inGroup(AccountGroup::Money)->with('holder:id,name')->get()
            ->map(fn (LedgerAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'kind' => $a->kind?->value,
                'kind_label' => $a->kind?->label(),
                'holder' => $a->holder?->name,
                'active' => $a->active,
                'balance_cents' => $this->books->balance($a),
            ])
            ->filter(fn (array $a) => $a['active'] || $a['balance_cents'] !== 0)
            ->values()->all();

        $debts = LedgerAccount::query()->inGroup(AccountGroup::OwedToUs, AccountGroup::WeOwe)->get()
            ->map(fn (LedgerAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'group' => $a->group->value,
                'balance_cents' => ($a->group->isDebitNormal() ? 1 : -1) * $this->books->balance($a),
            ])
            ->filter(fn (array $a) => $a['balance_cents'] !== 0)
            ->values()->all();

        $funds = Fund::query()->with('event:id,name')->orderByRaw("CASE kind WHEN 'general' THEN 0 WHEN 'restricted' THEN 1 ELSE 2 END")->orderBy('closed_at')->orderBy('name')->get()
            ->map(fn (Fund $f) => [
                'id' => $f->id,
                'name' => $f->name,
                'kind' => $f->kind->value,
                'kind_label' => $f->kind->label(),
                'event_id' => $f->event_id,
                'closed' => $f->isClosed(),
                'balance_cents' => $this->books->fundBalance($f),
            ])->values()->all();

        $recent = JournalEntry::query()->with(['lines', 'reversal:id,reverses_id'])->latest('created_at')->limit(15)->get()
            ->map(fn (JournalEntry $e) => EntrySummary::of($e))->values()->all();

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user), 'sign_off' => $this->access->canSignOff($user)],
            'financial_year' => FinancialYear::containing(CarbonImmutable::now(), (int) config('accounts.financial_year_starts', 1))->label(),
            'opening' => $opening === null ? null : [
                'id' => $opening->id,
                'number' => $opening->number,
                'opens_on' => $opening->entered_on->toDateString(),
                'signed_off' => $opening->isSignedOff(),
                'signed_off_by' => $opening->signedOffBy?->name,
                'entered_by_me' => $opening->entered_by === $user->id,
            ],
            'money' => $money,
            'money_total_cents' => array_sum(array_column($money, 'balance_cents')),
            'debts' => $debts,
            'funds' => $funds,
            'recent' => $recent,
            'held_too_long' => $this->holdings->overdue(),
            'handovers_waiting' => $this->access->canKeepBooks($user) ? CashHandover::query()->pending()->with(['from', 'to', 'starter:id,name'])->oldest()->get()
                ->filter(fn (CashHandover $h) => $h->to->holder_id === null && $h->started_by !== $user->id)
                ->map(fn (CashHandover $h) => ['id' => $h->id, 'from' => $h->from->name, 'to' => $h->to->name, 'amount_cents' => $h->amount_cents, 'handed_on' => $h->handed_on->toDateString(), 'started_by' => $h->starter?->name])
                ->values()->all() : [],
            'not_yet_in_books' => $opening === null ? 0 : array_sum($this->backfill->pending()),
            'options' => $this->pickers->all(),
            'controls' => $this->controls($opening),
        ];
    }

    /** What is waiting in the controls: payments to approve, sign-offs, statement lines to match, the next month to close. @return array<string, mixed> */
    private function controls(?JournalEntry $opening): array
    {
        $next = null;
        if ($opening !== null) {
            $lastClosed = $this->periods->lastClosed();
            $candidate = $lastClosed === null ? Periods::monthOf($opening->entered_on) : $lastClosed->month->addMonthNoOverflow();
            if ($candidate->endOfMonth()->lessThan(CarbonImmutable::now()->startOfDay())) {
                $next = ['value' => $candidate->format('Y-m'), 'label' => Periods::label($candidate)];
            }
        }
        $latestReconciliations = BankReconciliation::query()->latest('created_at')->get()->unique(fn (BankReconciliation $r) => $r->ledger_account_id.$r->month->format('Y-m'));

        return [
            'awaiting_approval' => PaymentApproval::query()->pending()->count(),
            'to_sign_off' => $latestReconciliations->whereNull('signed_off_at')->count()
                + CashCount::query()->where('difference_cents', '!=', 0)->whereNull('signed_off_at')->count()
                + AccountingPeriod::query()->whereNotNull('closed_at')->whereNull('signed_off_at')->count()
                + LedgerImport::query()->whereNull('signed_off_at')->count(),
            'statement_lines_unmatched' => BankStatementLine::query()->unmatched()->count(),
            'next_month_to_close' => $next,
        ];
    }
}
