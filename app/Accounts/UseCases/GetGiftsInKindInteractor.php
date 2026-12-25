<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Fundraising\Entities\Models\Supporter;
use App\IAM\Entities\Models\User;

/** The gifts in kind entered, newest first, shown apart from the money (accounting policy 6). */
final readonly class GetGiftsInKindInteractor
{
    public function __construct(private AccountsAccess $access, private Pickers $pickers) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $gifts = JournalEntry::query()->where('kind', EntryKind::InKind)->with(['lines.account:id,name', 'lines.fund:id,name,kind', 'reversal:id,reverses_id,number'])
            ->latest('entered_on')->latest('created_at')->limit(100)->get()
            ->map(function (JournalEntry $e): array {
                /** @var JournalLine $cost */
                $cost = $e->lines->firstOrFail(fn (JournalLine $l) => $l->amount_cents > 0);

                return [
                    'id' => $e->id,
                    'number' => $e->number,
                    'entered_on' => $e->entered_on->toDateString(),
                    'giver' => $e->counterparty,
                    'description' => $cost->memo ?? $e->description,
                    'replaced' => $cost->account->name,
                    'for' => $cost->fund === null || $cost->fund->isGeneral() ? null : $cost->fund->name,
                    'value_cents' => $cost->amount_cents,
                    'has_evidence' => $e->evidence_path !== null,
                    'reversed' => $e->reversal !== null,
                ];
            });
        $choices = $this->pickers->all();

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user)],
            'gifts' => $gifts->values()->all(),
            'total_cents' => (int) $gifts->where('reversed', false)->sum('value_cents'),
            'expense_accounts' => array_values(array_filter($choices['pay_accounts'], fn (array $a) => $a['group'] === AccountGroup::Expenditure->value)),
            'funds' => $choices['funds'],
            'events' => $choices['events'],
            'supporters' => Supporter::query()->orderBy('name')->get(['id', 'name'])->map(fn (Supporter $s) => ['id' => $s->id, 'name' => $s->name])->all(),
            'today' => $choices['today'],
        ];
    }
}
