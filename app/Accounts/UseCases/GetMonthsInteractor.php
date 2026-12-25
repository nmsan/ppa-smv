<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\AccountingPeriod;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The months of the books, newest first: which are closed and signed off, and what is left to do for the next. */
final readonly class GetMonthsInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books, private MonthChecklist $checklist) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $opening = $this->books->opening();
        $can = ['keep' => $this->access->canKeepBooks($user), 'sign_off' => $this->access->canSignOff($user)];
        if ($opening === null) {
            return ['can' => $can, 'opens_on' => null, 'months' => []];
        }

        $periods = AccountingPeriod::query()->with(['closer:id,name', 'signer:id,name', 'reopener:id,name'])->get()->keyBy(fn (AccountingPeriod $p) => $p->month->format('Y-m'));
        $today = CarbonImmutable::now()->startOfDay();
        $months = [];
        $nextToClose = null;
        for ($m = Periods::monthOf($opening->entered_on); $m->lessThanOrEqualTo($today); $m = $m->addMonthNoOverflow()) {
            $period = $periods[$m->format('Y-m')] ?? null;
            $ended = $m->endOfMonth()->lessThan($today);
            $status = match (true) {
                $period?->isSignedOff() => 'signed_off',
                $period?->isClosed() => 'closed',
                $ended => 'open',
                default => 'current',
            };
            $row = [
                'month' => $m->format('Y-m'),
                'label' => Periods::label($m),
                'status' => $status,
                'closed_by' => $period?->closer?->name,
                'closed_at' => $period?->closed_at?->toIso8601String(),
                'closed_by_me' => $period !== null && $period->closed_by === $user->id,
                'signed_off_by' => $period?->signer?->name,
                'reopened_by' => $period?->reopener?->name,
                'reopen_reason' => $period?->reopen_reason,
                'checks' => [],
                'held_by_others' => [],
            ];
            if ($status === 'open' && $nextToClose === null) {
                $nextToClose = $m->format('Y-m');
                $row['checks'] = $this->plain($this->checklist->toClose($m));
                $row['held_by_others'] = $this->checklist->heldByOthers($m);
            }
            if ($status === 'closed') {
                $row['checks'] = $this->plain($this->checklist->toSignOff($m));
                $row['held_by_others'] = $this->checklist->heldByOthers($m);
            }
            $months[] = $row;
        }

        $lastClosed = collect($months)->filter(fn (array $r) => in_array($r['status'], ['closed', 'signed_off'], true))->last();

        return [
            'can' => $can,
            'opens_on' => $opening->entered_on->toDateString(),
            'next_to_close' => $nextToClose,
            'last_closed' => $lastClosed['month'] ?? null,
            'months' => array_reverse($months),
        ];
    }

    /** @param  list<array{label: string, done: bool}>  $checks  @return list<array{label: string, done: bool}> */
    private function plain(array $checks): array
    {
        return array_map(fn (array $c) => ['label' => $c['label'], 'done' => $c['done']], $checks);
    }
}
