<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/**
 * Each supplier agreed with or paid ahead: the fee agreed, what they have
 * been paid, what their bills came to, what they still hold of the
 * association's money and how long they have held it, and what is still due.
 */
final readonly class GetAdvancesInteractor
{
    public function __construct(private AccountsAccess $access, private OwnBalances $balances, private Pickers $pickers, private Books $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $opensOn = $this->books->opening()?->entered_on;
        $today = CarbonImmutable::now()->startOfDay();
        $advances = SupplierAdvance::query()->with('fund.event:id,name')->latest('created_at')->get();
        $held = $this->balances->forAll($advances);

        $rows = $advances->map(function (SupplierAdvance $a) use ($held, $opensOn, $today): array {
            $movements = $this->balances->movements($a);
            $sum = fn (EntryKind $kind) => array_sum(array_map(fn (array $m) => $m['kind'] === $kind ? $m['cents'] : 0, $movements));
            $paid = $a->in_opening_cents + $sum(EntryKind::Payment);
            $firstPaid = collect($movements)->firstWhere('kind', EntryKind::Payment)['entered_on'] ?? null;
            $since = $a->in_opening_cents > 0 ? $opensOn : ($firstPaid === null ? null : CarbonImmutable::parse($firstPaid));

            return [
                'id' => $a->id,
                'supplier' => $a->supplier,
                'description' => $a->description,
                'for' => $a->fund === null || $a->fund->isGeneral() ? null : ($a->fund->event?->name ?? $a->fund->name),
                'for_event' => $a->fund?->kind === FundKind::Event,
                'agreed_cents' => $a->agreed_cents,
                'agreed_on' => $a->agreed_on?->toDateString(),
                'has_agreement' => $a->evidence_path !== null,
                'paid_cents' => $paid,
                'billed_cents' => -$sum(EntryKind::Adjustment),
                'refunded_cents' => -$sum(EntryKind::Receipt),
                'held_cents' => $held[$a->id],
                'due_cents' => $a->agreed_cents === null ? null : $a->agreed_cents - $paid,
                'held_days' => $held[$a->id] > 0 && $since !== null ? (int) $since->diffInDays($today) : null,
                'movements' => array_map(fn (array $m) => [
                    'entry_id' => $m['entry_id'],
                    'number' => $m['number'],
                    'entered_on' => $m['entered_on'],
                    'what' => match ($m['kind']) {
                        EntryKind::Payment => 'Paid',
                        EntryKind::Adjustment => 'Bill set against it',
                        EntryKind::Receipt => 'Returned',
                        default => $m['kind']->label(),
                    }.($m['reversal'] ? ' (reversed)' : ''),
                    'cents' => $m['cents'],
                ], $movements),
            ];
        });

        $choices = $this->pickers->all();

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user)],
            'opens_on' => $opensOn?->toDateString(),
            // Open first (still holding money or still due), then the settled, newest first within each.
            'advances' => $rows->sortBy(fn (array $r) => $r['held_cents'] > 0 || ($r['due_cents'] ?? 0) > 0 ? 0 : 1)->values()->all(),
            'held_cents' => (int) $rows->sum('held_cents'),
            'due_cents' => (int) $rows->sum(fn (array $r) => max(0, $r['due_cents'] ?? 0)),
            'opening_unclaimed_cents' => $this->balances->unclaimedOpening(SupplierAdvance::class),
            'money_accounts' => $choices['money_accounts'],
            'expense_accounts' => array_values(array_filter($choices['pay_accounts'], fn (array $a) => $a['group'] === AccountGroup::Expenditure->value)),
            'funds' => $choices['funds'],
            'events' => $choices['events'],
            'today' => $choices['today'],
        ];
    }
}
