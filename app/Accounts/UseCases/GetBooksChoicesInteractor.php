<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Events\Entities\Models\Event;
use App\IAM\Entities\Models\User;

/**
 * What the money forms elsewhere in the platform offer once the books are
 * open: the accounts the person may record money into, the suggestion for
 * each way of paying, and the funds a contribution can go to. Null while the
 * books are not open, so those forms stay exactly as they were.
 */
final readonly class GetBooksChoicesInteractor
{
    public function __construct(private Books $books, private MoneyAccounts $money, private AccountsAccess $access, private OwnBalances $balances) {}

    /** @return array{opens_on: string, money_accounts: list<array{id: string, name: string, kind: string}>, defaults: array<string, string>, funds: list<array{id: string, name: string, kind: string}>, advances: list<array{id: string, name: string, held_cents: int}>}|null */
    public function execute(User $user, ?Event $event = null): ?array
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
            'advances' => $event === null ? [] : $this->advancesFor($user, $event),
        ];
    }

    /**
     * Advances paid to the event's suppliers that still hold money: a bill can be "paid from" one.
     *
     * @return list<array{id: string, name: string, held_cents: int}>
     */
    private function advancesFor(User $user, Event $event): array
    {
        if (! $this->access->canKeepBooks($user)) {
            return [];
        }
        $advances = SupplierAdvance::query()->whereHas('fund', fn ($q) => $q->where('event_id', $event->id))->orderBy('supplier')->get();
        $held = $this->balances->forAll($advances);

        return $advances->filter(fn (SupplierAdvance $a) => $held[$a->id] > 0)
            ->map(fn (SupplierAdvance $a) => ['id' => PlatformPostings::FROM_ADVANCE.$a->id, 'name' => "Advance to {$a->label()}", 'held_cents' => $held[$a->id]])
            ->values()->all();
    }
}
