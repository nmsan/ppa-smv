<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\IAM\Entities\Models\User;

/**
 * What the money forms elsewhere in the platform offer once the books are
 * open: the accounts the person may record money into, the suggestion for
 * each way of paying, and the funds a contribution can go to. Null while the
 * books are not open, so those forms stay exactly as they were.
 */
final readonly class GetBooksChoicesInteractor
{
    public function __construct(private Books $books, private MoneyAccounts $money) {}

    /** @return array{opens_on: string, money_accounts: list<array{id: string, name: string, kind: string}>, defaults: array<string, string>, funds: list<array{id: string, name: string, kind: string}>}|null */
    public function execute(User $user): ?array
    {
        $opening = $this->books->opening();
        if ($opening === null) {
            return null;
        }

        return [
            'opens_on' => $opening->entered_on->toDateString(),
            'money_accounts' => $this->money->choicesFor($user),
            'defaults' => $this->money->defaultsFor($user),
            'funds' => Fund::query()->open()->whereIn('kind', [FundKind::General, FundKind::Restricted])->orderBy('kind')->orderBy('name')->get()
                ->map(fn (Fund $f) => ['id' => $f->id, 'name' => $f->name, 'kind' => $f->kind->value])->values()->all(),
        ];
    }
}
