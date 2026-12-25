<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\BankReconciliation;
use App\Accounts\Entities\Models\CashCount;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Exceptions\AccountsException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What must be done before a month is closed (each bank account reconciled,
 * the treasurer's cash counted, no payment still waiting for approval) and
 * before the reviewer signs the close off (the reconciliations and any count
 * that differed signed off). Cash held by others is shown, not required:
 * who may hold cash is still for the committee (open question 5).
 */
final readonly class MonthChecklist
{
    public function __construct(private Books $books, private BankReconciliations $reconciliations) {}

    /** @return list<array{label: string, done: bool, refusal: AccountsException}> */
    public function toClose(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $checks = [];

        foreach ($this->accounts(MoneyKind::Bank, $end) as $bank) {
            $latest = $this->reconciliations->latest($bank, $start);
            $checks[] = [
                'label' => "{$bank->name} reconciled",
                'done' => $latest !== null && $this->reconciliations->isCurrent($bank, $start),
                'refusal' => $latest === null ? AccountsException::bankNotReconciled($bank->name) : AccountsException::reconcileAgain($bank->name),
            ];
        }

        foreach ($this->accounts(MoneyKind::Cash, $end)->whereNull('holder_id') as $cash) {
            $moved = JournalLine::query()->where('ledger_account_id', $cash->id)
                ->whereHas('entry', fn (Builder $q) => $q->whereDate('entered_on', '>=', $start->toDateString())->whereDate('entered_on', '<=', $end->toDateString()))->exists();
            if (! $moved && $this->books->balance($cash, $end) === 0) {
                continue;
            }
            $checks[] = [
                'label' => "{$cash->name} counted",
                'done' => CashCount::query()->where('ledger_account_id', $cash->id)->whereDate('counted_on', '>=', $start->toDateString())->whereDate('counted_on', '<=', $end->toDateString())->exists(),
                'refusal' => AccountsException::cashNotCounted($cash->name),
            ];
        }

        $checks[] = [
            'label' => 'No payment waiting for approval',
            'done' => ! PaymentApproval::query()->pending()->whereDate('entered_on', '<=', $end->toDateString())->exists(),
            'refusal' => AccountsException::paymentsAwaitingApproval(),
        ];

        return $checks;
    }

    /** @return list<array{label: string, done: bool, refusal: AccountsException}> */
    public function toSignOff(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $checks = [];
        foreach ($this->accounts(MoneyKind::Bank, $end) as $bank) {
            $latest = $this->reconciliations->latest($bank, $start);
            $checks[] = [
                'label' => "{$bank->name} reconciliation signed off",
                'done' => $latest instanceof BankReconciliation && $latest->signed_off_at !== null,
                'refusal' => AccountsException::stillToSignOff("the {$bank->name} reconciliation"),
            ];
        }
        $unsigned = CashCount::query()->whereDate('counted_on', '>=', $start->toDateString())->whereDate('counted_on', '<=', $end->toDateString())
            ->where('difference_cents', '!=', 0)->whereNull('signed_off_at')->count();
        $checks[] = [
            'label' => 'Cash counts that differed signed off',
            'done' => $unsigned === 0,
            'refusal' => AccountsException::stillToSignOff('the cash counts that differed'),
        ];

        return $checks;
    }

    /** Cash others held at the month end, for the reviewer to see. @return list<array{name: string, balance_cents: int}> */
    public function heldByOthers(CarbonImmutable $month): array
    {
        $end = $month->endOfMonth()->startOfDay();

        return $this->accounts(MoneyKind::Cash, $end)->whereNotNull('holder_id')
            ->map(fn (LedgerAccount $a) => ['name' => $a->name, 'balance_cents' => $this->books->balance($a, $end)])
            ->filter(fn (array $a) => $a['balance_cents'] !== 0)
            ->values()->all();
    }

    /** @return Collection<int, LedgerAccount> */
    private function accounts(MoneyKind $kind, CarbonImmutable $end): Collection
    {
        return LedgerAccount::query()->inGroup(AccountGroup::Money)->where('kind', $kind)->get()
            ->filter(fn (LedgerAccount $a) => $a->active || $this->books->balance($a, $end) !== 0)
            ->values();
    }
}
