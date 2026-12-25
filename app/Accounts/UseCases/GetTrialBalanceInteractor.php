<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Requests\MonthRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every account's balance as a debit or a credit, up to the end of a month.
 * The two columns are always equal, because every entry balances; the page
 * shows it, so anyone can check, and the auditor gets what they ask for first.
 */
final readonly class GetTrialBalanceInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user, MonthRequest $request): array
    {
        $this->access->ensureCanSeeBooks($user);
        $upTo = $request->start()->endOfMonth()->startOfDay();

        $sums = JournalLine::query()
            ->whereHas('entry', fn (Builder $q) => $q->whereDate('entered_on', '<=', $upTo->toDateString()))
            ->groupBy('ledger_account_id')
            ->selectRaw('ledger_account_id, SUM(amount_cents) as total')
            ->pluck('total', 'ledger_account_id');

        $rows = LedgerAccount::query()->orderBy('position')->get()
            ->map(fn (LedgerAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'group' => $a->group->value,
                'group_label' => $a->group->label(),
                'debit_cents' => max((int) ($sums[$a->id] ?? 0), 0),
                'credit_cents' => max(-(int) ($sums[$a->id] ?? 0), 0),
            ])
            ->filter(fn (array $r) => $r['debit_cents'] !== 0 || $r['credit_cents'] !== 0)
            ->values()->all();

        $debits = array_sum(array_column($rows, 'debit_cents'));
        $credits = array_sum(array_column($rows, 'credit_cents'));

        return [
            'as_of' => $upTo->toDateString(),
            'month' => $upTo->format('Y-m'),
            'rows' => $rows,
            'total_debit_cents' => $debits,
            'total_credit_cents' => $credits,
            'balanced' => $debits === $credits,
            'funds' => Fund::query()->orderBy('name')->get()
                ->map(fn (Fund $f) => ['id' => $f->id, 'name' => $f->name, 'kind_label' => $f->kind->label(), 'balance_cents' => $this->books->fundBalance($f, $upTo)])
                ->filter(fn (array $f) => $f['balance_cents'] !== 0)
                ->values()->all(),
        ];
    }
}
