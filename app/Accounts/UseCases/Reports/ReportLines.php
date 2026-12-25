<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The journal lines of a period, each with what its entry was. A reversal
 * counts as the kind of entry it cancels, so a reversed receipt reduces
 * receipts rather than showing as a payment.
 *
 * @phpstan-type Line object{id: string, journal_entry_id: string, amount_cents: int, fund_id: ?string, source_type: ?string, source_id: ?string, memo: ?string, kind: EntryKind, reversal: bool, entered_on: string, number: string, description: string, counterparty: ?string, cheque_number: ?string, group: AccountGroup, code: string, account: string, account_id: string, position: int}
 */
final readonly class ReportLines
{
    /** @return Collection<int, object> */
    public function between(?CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $query = JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->leftJoin('journal_entries as r', 'r.id', '=', 'e.reverses_id')
            ->join('ledger_accounts as a', 'a.id', '=', 'journal_lines.ledger_account_id')
            ->whereDate('e.entered_on', '<=', $to->toDateString());
        if ($from !== null) {
            $query->whereDate('e.entered_on', '>=', $from->toDateString());
        }

        return $query->orderBy('e.entered_on')->orderBy('e.created_at')->orderBy('journal_lines.position')
            ->toBase()
            ->get([
                'journal_lines.id', 'journal_lines.journal_entry_id', 'journal_lines.amount_cents', 'journal_lines.fund_id', 'journal_lines.memo',
                'journal_lines.source_type', 'journal_lines.source_id',
                'e.kind as entry_kind', 'r.kind as reversed_kind', 'e.entered_on', 'e.number', 'e.description', 'e.counterparty', 'e.cheque_number',
                'a.group as account_group', 'a.code', 'a.name as account', 'a.id as account_id', 'a.position',
            ])
            ->map(function (object $l): object {
                $kind = EntryKind::from($l->entry_kind);
                $l->reversal = $kind === EntryKind::Reversal;
                $l->kind = $l->reversal && $l->reversed_kind !== null ? EntryKind::from($l->reversed_kind) : $kind;
                $l->group = AccountGroup::from($l->account_group);
                $l->amount_cents = (int) $l->amount_cents;
                $l->position = (int) $l->position;
                $l->entered_on = substr((string) $l->entered_on, 0, 10);

                return $l;
            });
    }
}
