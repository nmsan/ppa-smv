<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\CashCount;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The cash accounts, what the books say each holds, and the counts made. */
final readonly class GetCashCountsInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $last = CashCount::query()->latest('counted_on')->get()->unique('ledger_account_id')->keyBy('ledger_account_id');

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user), 'sign_off' => $this->access->canSignOff($user)],
            'accounts' => LedgerAccount::query()->inGroup(AccountGroup::Money)->where('kind', MoneyKind::Cash)->with('holder:id,name')->get()
                ->map(fn (LedgerAccount $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'holder' => $a->holder?->name,
                    'balance_cents' => $this->books->balance($a),
                    'last_counted_on' => $last->get($a->id)?->counted_on->toDateString(),
                    'active' => $a->active,
                ])
                ->filter(fn (array $a) => $a['active'] || $a['balance_cents'] !== 0)
                ->values()->all(),
            'counts' => CashCount::query()->with(['account:id,name', 'counter:id,name', 'signer:id,name', 'entry:id,number'])->latest('counted_on')->latest('created_at')->limit(40)->get()
                ->map(fn (CashCount $c) => [
                    'id' => $c->id,
                    'account' => $c->account->name,
                    'counted_on' => $c->counted_on->toDateString(),
                    'counted_cents' => $c->counted_cents,
                    'book_cents' => $c->book_cents,
                    'difference_cents' => $c->difference_cents,
                    'witness' => $c->witness,
                    'note' => $c->note,
                    'counted_by' => $c->counter?->name,
                    'counted_by_me' => $c->counted_by === $user->id,
                    'entry_id' => $c->journal_entry_id,
                    'entry_number' => $c->entry?->number,
                    'signed_off_by' => $c->signer?->name,
                    'needs_sign_off' => $c->needsSignOff(),
                ])->values()->all(),
            'today' => CarbonImmutable::now()->toDateString(),
        ];
    }
}
