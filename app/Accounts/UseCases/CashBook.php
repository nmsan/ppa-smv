<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The two books people read: a money account month by month, laid out as the
 * treasurer's sheet was (balance brought down, the month's receipts and
 * payments with a running balance, balance carried down), and an event's fund
 * from its first money to now.
 */
final readonly class CashBook
{
    public function __construct(private Books $books) {}

    /** @return array{brought_down_cents: int, rows: list<array<string, mixed>>, total_in_cents: int, total_out_cents: int, carried_down_cents: int} */
    public function month(LedgerAccount $account, CarbonImmutable $start): array
    {
        $sign = $account->group->isDebitNormal() ? 1 : -1;
        $end = $start->endOfMonth();
        $running = $this->books->balanceBefore($account, $start);
        $broughtDown = $sign * $running;

        $entries = JournalEntry::query()
            ->whereHas('lines', fn (Builder $q) => $q->where('ledger_account_id', $account->id))
            ->whereDate('entered_on', '>=', $start->toDateString())->whereDate('entered_on', '<=', $end->toDateString())
            ->with(['lines', 'reversal:id,reverses_id'])
            ->orderBy('entered_on')->orderBy('created_at')
            ->get();

        $rows = [];
        $in = 0;
        $out = 0;
        foreach ($entries as $entry) {
            $net = (int) $entry->lines->where('ledger_account_id', $account->id)->sum('amount_cents');
            $running += $net;
            $in += max($net, 0);
            $out += max(-$net, 0);
            $rows[] = [
                ...EntrySummary::of($entry),
                'in_cents' => max($net, 0),
                'out_cents' => max(-$net, 0),
                'balance_cents' => $sign * $running,
            ];
        }

        return [
            'brought_down_cents' => $broughtDown,
            'rows' => $rows,
            'total_in_cents' => $in,
            'total_out_cents' => $out,
            'carried_down_cents' => $sign * $running,
        ];
    }

    /** @return array{rows: list<array<string, mixed>>, total_in_cents: int, total_out_cents: int, balance_cents: int, by_account: list<array<string, mixed>>} */
    public function fund(Fund $fund): array
    {
        $entries = JournalEntry::query()
            ->whereHas('lines', fn (Builder $q) => $q->where('fund_id', $fund->id))
            ->with(['lines.account', 'reversal:id,reverses_id'])
            ->orderBy('entered_on')->orderBy('created_at')
            ->get();

        $rows = [];
        $in = 0;
        $out = 0;
        $running = 0;
        $byAccount = [];
        foreach ($entries as $entry) {
            $mine = $entry->lines->where('fund_id', $fund->id);
            $net = -(int) $mine->sum('amount_cents');
            $running += $net;
            $in += max($net, 0);
            $out += max(-$net, 0);
            foreach ($mine as $line) {
                /** @var JournalLine $line */
                $key = $line->account->name;
                $byAccount[$key] ??= ['account' => $key, 'group' => $line->account->group->value, 'cents' => 0];
                $byAccount[$key]['cents'] += $line->account->group === AccountGroup::Expenditure ? $line->amount_cents : -$line->amount_cents;
            }
            $rows[] = [
                ...EntrySummary::of($entry),
                'via' => $entry->lines->filter(fn (JournalLine $l) => $l->account->isMoney())->map(fn (JournalLine $l) => $l->account->name)->unique()->implode(', ') ?: null,
                'in_cents' => max($net, 0),
                'out_cents' => max(-$net, 0),
                'balance_cents' => $running,
            ];
        }

        return [
            'rows' => $rows,
            'total_in_cents' => $in,
            'total_out_cents' => $out,
            'balance_cents' => $running,
            'by_account' => array_values(array_filter($byAccount, fn (array $a) => $a['cents'] !== 0)),
        ];
    }
}
