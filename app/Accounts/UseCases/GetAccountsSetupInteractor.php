<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;

/** Setting up the books: money accounts, restricted funds, and the opening position the books start from. */
final readonly class GetAccountsSetupInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books, private PlatformBackfill $backfill) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $opening = $this->books->opening();

        return [
            'can_keep' => $this->access->canKeepBooks($user),
            'money_accounts' => LedgerAccount::query()->inGroup(AccountGroup::Money)->with('holder:id,name')->get()
                ->map(fn (LedgerAccount $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'kind' => $a->kind?->value,
                    'kind_label' => $a->kind?->label(),
                    'details' => $a->details,
                    'holder_id' => $a->holder_id,
                    'holder' => $a->holder?->name,
                    'active' => $a->active,
                ])->values()->all(),
            'restricted_funds' => Fund::query()->where('kind', FundKind::Restricted)->orderBy('name')->get()
                ->map(fn (Fund $f) => ['id' => $f->id, 'name' => $f->name, 'description' => $f->description, 'closed' => $f->isClosed()])->values()->all(),
            'kinds' => array_map(fn (MoneyKind $k) => ['value' => $k->value, 'label' => $k->label()], [MoneyKind::Bank, MoneyKind::Cash, MoneyKind::Provider]),
            'holders' => User::query()->role(array_map(fn (Role $r) => $r->value, [...Role::adminPortal(), Role::CommitteeMember]))->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all(),
            'opening' => $opening === null ? null : ['id' => $opening->id, 'number' => $opening->number, 'opens_on' => $opening->entered_on->toDateString(), 'signed_off' => $opening->isSignedOff()],
            'opening_accounts' => LedgerAccount::query()->active()->inGroup(AccountGroup::Money, AccountGroup::OwedToUs, AccountGroup::WeOwe)->get()
                ->map(fn (LedgerAccount $a) => ['id' => $a->id, 'name' => $a->name, 'group' => $a->group->value, 'group_label' => $a->group->label()])->values()->all(),
            // Platform records since the opening that are not in the books yet.
            'not_yet_in_books' => $opening === null ? null : $this->backfill->pending(),
            'today' => CarbonImmutable::now()->toDateString(),
        ];
    }
}
