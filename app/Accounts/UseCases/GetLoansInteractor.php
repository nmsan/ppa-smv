<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Loan;
use App\Fundraising\Entities\Models\Supporter;
use App\IAM\Entities\Models\User;

/** Who lent the association money, what each has been repaid or forgiven, and what is still owed to each. */
final readonly class GetLoansInteractor
{
    public function __construct(private AccountsAccess $access, private OwnBalances $balances, private Pickers $pickers, private Books $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $loans = Loan::query()->with('fund:id,name,kind')->orderBy('received_on')->get();
        $owed = $this->balances->forAll($loans);

        $rows = $loans->map(function (Loan $loan) use ($owed): array {
            $movements = $this->balances->movements($loan);
            $sum = fn (EntryKind $kind) => array_sum(array_map(fn (array $m) => $m['kind'] === $kind ? $m['cents'] : 0, $movements));

            return [
                'id' => $loan->id,
                'lender' => $loan->lender,
                'for' => $loan->fund === null || $loan->fund->isGeneral() ? null : $loan->fund->name,
                'received_on' => $loan->received_on->toDateString(),
                'terms' => $loan->terms,
                'in_opening_cents' => $loan->in_opening_cents,
                'received_cents' => $loan->in_opening_cents + $sum(EntryKind::Receipt),
                'repaid_cents' => -$sum(EntryKind::Payment),
                'forgiven_cents' => -$sum(EntryKind::Adjustment),
                'outstanding_cents' => $owed[$loan->id],
                'movements' => array_map(fn (array $m) => [
                    'entry_id' => $m['entry_id'],
                    'number' => $m['number'],
                    'entered_on' => $m['entered_on'],
                    'what' => match ($m['kind']) {
                        EntryKind::Receipt => 'Received',
                        EntryKind::Payment => 'Repaid',
                        EntryKind::Adjustment => 'Forgiven',
                        default => $m['kind']->label(),
                    }.($m['reversal'] ? ' (reversed)' : ''),
                    'cents' => $m['cents'],
                ], $movements),
            ];
        })->sortByDesc(fn (array $r) => $r['outstanding_cents'] > 0)->values();

        $choices = $this->pickers->all();

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user)],
            'opens_on' => $this->books->opening()?->entered_on->toDateString(),
            'loans' => $rows->all(),
            'outstanding_cents' => (int) $rows->sum('outstanding_cents'),
            'opening_unclaimed_cents' => $this->balances->unclaimedOpening(Loan::class),
            'money_accounts' => $choices['money_accounts'],
            'funds' => $choices['funds'],
            'events' => $choices['events'],
            'supporters' => Supporter::query()->orderBy('name')->get(['id', 'name'])->map(fn (Supporter $s) => ['id' => $s->id, 'name' => $s->name])->all(),
            'today' => $choices['today'],
        ];
    }
}
