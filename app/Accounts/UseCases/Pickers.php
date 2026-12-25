<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The choices the forms offer. Events stay on the list while planned or
 * running, for 90 days after they are held or cancelled, and for as long
 * as their fund is open, so late bills can still be paid; then they drop
 * off the list (never out of the reports), and it stays short over the years.
 */
final class Pickers
{
    /** @return array<string, mixed> */
    public function all(): array
    {
        return [
            'money_accounts' => $this->accounts(AccountGroup::Money)->all(),
            // Loans (other than one received with a deposit), advances and equipment are entered on their own pages.
            'receive_accounts' => $this->accounts(AccountGroup::Income, AccountGroup::WeOwe, AccountGroup::OwedToUs)->reject(fn (array $a) => in_array($a['code'], ['advances-paid', 'equipment'], true))->values()->all(),
            'pay_accounts' => $this->accounts(AccountGroup::Expenditure, AccountGroup::WeOwe, AccountGroup::OwedToUs)->reject(fn (array $a) => isset(LineResolver::OWN_PAGES[$a['code']]))->values()->all(),
            'all_accounts' => $this->accounts(...AccountGroup::cases())->reject(fn (array $a) => isset(LineResolver::OWN_PAGES[$a['code']]))->values()->all(),
            'funds' => Fund::query()->open()->whereIn('kind', [FundKind::General, FundKind::Restricted])->orderBy('kind')->orderBy('name')->get()
                ->map(fn (Fund $f) => ['id' => $f->id, 'name' => $f->name, 'kind' => $f->kind->value])->values()->all(),
            'events' => $this->events(),
            'today' => CarbonImmutable::now()->toDateString(),
        ];
    }

    /** @return Collection<int, array{id: string, name: string, group: string, kind: ?string, needs_fund: bool}> */
    private function accounts(AccountGroup ...$groups): Collection
    {
        return LedgerAccount::query()->active()->inGroup(...$groups)->get()
            ->map(fn (LedgerAccount $a) => ['id' => $a->id, 'name' => $a->name, 'group' => $a->group->value, 'kind' => $a->kind?->value, 'needs_fund' => $a->group->needsFund(), 'code' => $a->code])
            ->values();
    }

    /** @return list<array{id: string, name: string, date: string}> */
    private function events(): array
    {
        $cutoff = CarbonImmutable::now()->subDays(90);

        return Event::query()
            ->where(fn (Builder $q) => $q
                ->whereIn('status', [EventStatus::Draft, EventStatus::OnSale, EventStatus::Closed])
                ->orWhere('held_at', '>=', $cutoff)
                ->orWhere('cancelled_at', '>=', $cutoff)
                ->orWhereIn('id', Fund::query()->open()->whereNotNull('event_id')->select('event_id')))
            ->orderByDesc('starts_at')
            ->get(['id', 'name', 'starts_at'])
            ->map(fn (Event $e) => ['id' => $e->id, 'name' => $e->name, 'date' => $e->starts_at->format('j M Y')])
            ->values()->all();
    }
}
