<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\MonthRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** One account's book for a month. For a bank or cash account this is the cash book; for any other, its ledger. */
final readonly class GetCashBookInteractor
{
    public function __construct(private AccountsAccess $access, private CashBook $book) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $accountId, MonthRequest $request): array
    {
        $this->access->ensureCanSeeBooks($user);
        $account = LedgerAccount::query()->find($accountId) ?? throw AccountsException::accountNotFound();
        $start = $request->start();
        $thisMonth = CarbonImmutable::now()->startOfMonth();

        return [
            'account' => [
                'id' => $account->id,
                'name' => $account->name,
                'group' => $account->group->value,
                'group_label' => $account->group->label(),
                'is_money' => $account->isMoney(),
            ],
            'month' => [
                'value' => $start->format('Y-m'),
                'label' => $start->format('F Y'),
                'previous' => $start->subMonth()->format('Y-m'),
                'next' => $start->lessThan($thisMonth) ? $start->addMonth()->format('Y-m') : null,
            ],
            'book' => $this->book->month($account, $start),
            'money_accounts' => LedgerAccount::query()->inGroup(AccountGroup::Money)->get(['id', 'name'])->map(fn (LedgerAccount $a) => ['id' => $a->id, 'name' => $a->name])->values()->all(),
        ];
    }
}
