<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Import;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Events\Entities\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reads the treasurer's mapping file into entries, collecting every problem
 * with its line number, so one check shows all that is wrong rather than
 * the first. Nothing is posted here.
 */
final class ImportPlan
{
    /** @var list<PlannedEntry> */
    public array $entries = [];

    /** @var list<string> */
    public array $errors = [];

    /** @var array<string, int> what each ref banked, to check a reversal against */
    private array $banked = [];

    /** @var Collection<string, LedgerAccount> */
    private Collection $accounts;

    /** @var Collection<string, Fund> by lower-case name */
    private Collection $funds;

    /**
     * @param  list<array{line: int, values: array<string, string>}>  $rows
     * @param  list<string>  $newEvents  names of events the events file will create
     */
    public function __construct(array $rows, private CarbonImmutable $opensOn, private array $newEvents = [])
    {
        $this->accounts = LedgerAccount::query()->get()->keyBy('code');
        $this->funds = Fund::query()->get()->keyBy(fn (Fund $f) => mb_strtolower($f->name));

        $groups = [];
        foreach ($rows as $row) {
            $ref = $row['values']['ref'];
            if ($ref === '') {
                $this->errors[] = "Line {$row['line']}: give the entry a ref.";

                continue;
            }
            $groups[$ref][] = $row;
        }
        $refs = [];
        foreach ($groups as $ref => $group) {
            $this->plan((string) $ref, $group, $refs);
            $refs[(string) $ref] = true;
        }
        // Posted in date order; on one day, in the file's order.
        usort($this->entries, fn (PlannedEntry $a, PlannedEntry $b) => [$a->date->toDateString(), $a->line] <=> [$b->date->toDateString(), $b->line]);
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /**
     * @param  list<array{line: int, values: array<string, string>}>  $group
     * @param  array<string, true>  $earlier
     */
    private function plan(string $ref, array $group, array $earlier): void
    {
        $first = $group[0]['values'];
        $at = $group[0]['line'];
        $where = "Line {$at} ({$ref})";
        $kind = strtolower($first['kind']);
        if ($kind === Mapping::SKIP) {
            return;
        }
        $errors = count($this->errors);

        $date = SheetValues::date($first['date']);
        if ($date === null) {
            $this->errors[] = "{$where}: give the date as 2025-03-14.";
        } elseif ($date->lessThan($this->opensOn)) {
            $this->errors[] = "{$where}: it is dated before the books were opened on {$this->opensOn->format('j M Y')}.";
        } elseif ($date->greaterThan(CarbonImmutable::now()->startOfDay())) {
            $this->errors[] = "{$where}: the date cannot be in the future.";
        }
        $money = $this->accounts->get($first['money_account']);
        if ($money === null || ! $money->isMoney()) {
            $this->errors[] = "{$where}: \"{$first['money_account']}\" is not a bank or cash account. Use a code such as bank or cash-treasurer.";
        }
        $banked = SheetValues::cents($first['banked']);
        if ($banked === null || $banked === 0) {
            $this->errors[] = "{$where}: \"banked\" must say what the bank or cash book shows for it.";
        }
        foreach (['description', 'counterparty'] as $field) {
            if (PersonalData::found($first[$field])) {
                $this->errors[] = "{$where}: remove the NIC, phone or account number from {$field}.";
            }
        }

        $reverses = null;
        $lines = [];
        if ($kind === Mapping::REVERSAL) {
            $reverses = $first['reverses'];
            if ($reverses === '' || ! isset($earlier[$reverses])) {
                $this->errors[] = "{$where}: \"reverses\" must name the ref of an earlier line in this file.";
            } elseif ($banked !== null && ($this->banked[$reverses] ?? null) !== -$banked) {
                $this->errors[] = "{$where}: it does not cancel {$reverses}, which banked ".Mapping::rupees($this->banked[$reverses] ?? 0).'.';
            }
        } elseif ($kind !== '') {
            $this->errors[] = "{$where}: kind is left empty, or is skip or reversal.";
        } else {
            $lines = $this->lines($group, $money);
            $sum = array_sum(array_column($lines, 'cents'));
            if ($banked !== null && $lines !== [] && $sum !== $banked) {
                $this->errors[] = "{$where}: its lines add up to ".Mapping::rupees($sum).' but '.Mapping::rupees($banked).' was banked. Gross it up or split it so they agree.';
            }
        }
        if ($banked !== null) {
            $this->banked[$ref] = $banked;
        }
        if (count($this->errors) > $errors || $date === null || $money === null || $banked === null) {
            return;
        }

        $allMoney = $lines !== [] && array_filter($lines, fn (array $l) => ! $l['account']->isMoney()) === [];
        $this->entries[] = new PlannedEntry(
            ref: $ref,
            line: $at,
            date: $date,
            kind: $kind === Mapping::REVERSAL ? EntryKind::Reversal : ($allMoney ? EntryKind::Transfer : ($banked > 0 ? EntryKind::Receipt : EntryKind::Payment)),
            moneyAccount: $money,
            banked: $banked,
            lines: $lines,
            description: $first['description'] !== '' ? $first['description'] : ($banked > 0 ? 'Received' : 'Paid'),
            counterparty: $first['counterparty'] === '' ? null : $first['counterparty'],
            cheque: $first['cheque'] === '' ? null : $first['cheque'],
            reverses: $reverses,
        );
    }

    /**
     * @param  list<array{line: int, values: array<string, string>}>  $group
     * @return list<array{line: int, account: LedgerAccount, cents: int, fund: ?Fund, eventName: ?string, party: ?string, memo: ?string}>
     */
    private function lines(array $group, ?LedgerAccount $money): array
    {
        $lines = [];
        foreach ($group as $row) {
            $v = $row['values'];
            $where = "Line {$row['line']} ({$v['ref']})";
            $account = $this->accounts->get($v['account']);
            $cents = SheetValues::cents($v['amount']);
            if ($v['account'] === '') {
                $this->errors[] = "{$where}: say which account it is for (a code such as donations, tickets or loans-received).";

                continue;
            }
            if ($account === null) {
                $this->errors[] = "{$where}: there is no account with the code \"{$v['account']}\".";

                continue;
            }
            if ($money !== null && $account->id === $money->id) {
                $this->errors[] = "{$where}: the money cannot come from the account it goes into.";
            }
            if ($account->code === EquipmentItem::accountCode() || $account->group === AccountGroup::Funds) {
                $this->errors[] = "{$where}: {$account->name} is entered on its own page, not brought in.";
            }
            if ($cents === null || $cents === 0) {
                $this->errors[] = "{$where}: give the amount, plus for money in and minus for money out.";
            }
            $party = $v['party'] === '' ? null : $v['party'];
            $needsParty = in_array($account->code, [Loan::accountCode(), SupplierAdvance::accountCode()], true);
            if ($needsParty && $party === null) {
                $this->errors[] = "{$where}: say who, in \"party\": the lender for a loan, the supplier for an advance.";
            }
            if (! $needsParty && $party !== null) {
                $this->errors[] = "{$where}: \"party\" is only for loans and advances.";
            }
            foreach (['memo', 'party'] as $field) {
                if (PersonalData::found($v[$field])) {
                    $this->errors[] = "{$where}: remove the NIC, phone or account number from {$field}.";
                }
            }
            [$fund, $eventName] = $this->fund($account, $v, $where);
            if ($cents !== null) {
                $lines[] = ['line' => $row['line'], 'account' => $account, 'cents' => $cents, 'fund' => $fund, 'eventName' => $eventName, 'party' => $party, 'memo' => $v['memo'] === '' ? null : $v['memo']];
            }
        }

        return $lines;
    }

    /**
     * The fund an income or spending line belongs to: an event's, a restricted fund named in "fund", or the general fund.
     *
     * @param  array<string, string>  $v
     * @return array{0: ?Fund, 1: ?string} the fund, or the name of an event to be created by the events file
     */
    private function fund(LedgerAccount $account, array $v, string $where): array
    {
        if (! $account->group->needsFund()) {
            if ($v['fund'] !== '' || $v['event'] !== '') {
                $this->errors[] = "{$where}: {$account->name} belongs to no fund; leave fund and event empty.";
            }

            return [null, null];
        }
        if ($v['event'] !== '') {
            $event = Event::query()->where('name', $v['event'])->first();
            if ($event !== null) {
                return [Fund::forEvent($event), null];
            }
            if (in_array($v['event'], $this->newEvents, true)) {
                return [null, $v['event']];
            }
            $this->errors[] = "{$where}: there is no event called \"{$v['event']}\". Add it to the events file.";

            return [null, null];
        }
        if ($v['fund'] !== '' && mb_strtolower($v['fund']) !== 'general') {
            $fund = $this->funds->get(mb_strtolower($v['fund']));
            if ($fund === null) {
                $this->errors[] = "{$where}: there is no fund called \"{$v['fund']}\". Add it on Accounts → Setup first.";
            }

            return [$fund, null];
        }

        return [Fund::general(), null];
    }
}
