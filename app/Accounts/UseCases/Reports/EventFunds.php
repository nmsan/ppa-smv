<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\FinancialYear;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use App\Events\Entities\Models\Event;
use App\Events\UseCases\EventStatement;
use Illuminate\Support\Collection;

/**
 * Every event's money in the books beside the event's own statement, so a
 * difference shows: a sale not yet banked, a bill not yet verified, a pledge
 * not yet paid. Events held in a year, or all of them, side by side.
 */
final readonly class EventFunds
{
    public function __construct(private EventStatement $statements) {}

    public function for(?FinancialYear $year): Report
    {
        $events = Event::query()->orderBy('starts_at')->get()
            ->filter(fn (Event $e) => $year === null || $year->contains($e->starts_at));
        $funds = Fund::query()->whereIn('event_id', $events->pluck('id'))->get()->keyBy('event_id');
        $sums = $this->sums($funds);

        $rows = $events->map(function (Event $e) use ($funds, $sums): array {
            $fund = $funds->get($e->id);
            $in = $fund === null ? 0 : $sums[$fund->id]['income'] ?? 0;
            $out = $fund === null ? 0 : $sums[$fund->id]['spending'] ?? 0;
            $statement = (int) $this->statements->for($e)['result']['actual_cents'];

            return [$e->name, $e->starts_at->toDateString(), $in, $out, $in - $out, $statement, $in - $out - $statement];
        })->values();

        return new Report('event-funds', 'Event funds', $year === null ? 'All events' : 'Events held in the '.lcfirst($year->title()), [
            ReportTable::of(null, [
                'Event' => ReportTable::TEXT, 'Held on' => ReportTable::DATE, 'Income in the books' => ReportTable::MONEY, 'Spending in the books' => ReportTable::MONEY,
                'Result in the books' => ReportTable::MONEY, 'Result on the event' => ReportTable::MONEY, 'Difference' => ReportTable::MONEY,
            ], [
                ...$rows->map(fn (array $r) => ReportRow::line($r))->all(),
                ReportRow::total(['All these events', null, ...array_map(fn (int $i) => (int) $rows->sum($i), [2, 3, 4, 5, 6])]),
            ]),
        ], [
            'The result in the books is the event fund\'s income less its spending, before any surplus is moved to the general fund.',
            'A difference is usually money the event recorded that the books do not have yet: a bill not yet verified, an online order still being paid, a pledge, or a sale entered before the books were opened.',
        ]);
    }

    /**
     * @param  Collection<string, Fund>  $funds
     * @return array<string, array{income?: int, spending?: int}>
     */
    private function sums(Collection $funds): array
    {
        $sums = [];
        JournalLine::query()->join('ledger_accounts as a', 'a.id', '=', 'journal_lines.ledger_account_id')
            ->whereIn('journal_lines.fund_id', $funds->pluck('id'))
            ->whereIn('a.group', [AccountGroup::Income->value, AccountGroup::Expenditure->value])
            ->groupBy('journal_lines.fund_id', 'a.group')
            ->select(['journal_lines.fund_id', 'a.group as account_group'])
            ->selectRaw('SUM(journal_lines.amount_cents) as total')
            ->toBase()
            ->get()
            ->each(function (object $r) use (&$sums): void {
                $income = $r->account_group === AccountGroup::Income->value;
                $sums[$r->fund_id][$income ? 'income' : 'spending'] = $income ? -(int) $r->total : (int) $r->total;
            });

        return $sums;
    }
}
