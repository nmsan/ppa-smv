<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\IAM\Entities\Models\User;

/** The Year end page: the year's checks, its year-end adjustments, and who closed and signed it off. */
final readonly class GetYearEndInteractor
{
    public function __construct(private AccountsAccess $access, private Years $years, private YearEnd $yearEnd, private Pickers $pickers) {}

    /** @return array<string, mixed> */
    public function execute(User $user, ?int $startYear): array
    {
        $this->access->ensureCanSeeBooks($user);
        $year = $this->years->chosen($startYear);
        $record = $this->yearEnd->record($year);
        $closed = $record?->isClosed() ?? false;
        $funds = Fund::query()->pluck('name', 'id');
        $results = $closed ? ($record->results ?? []) : $this->yearEnd->results($year);
        $choices = $this->pickers->all();

        return [
            'year' => ['value' => $year->startYear, 'label' => $year->label(), 'title' => $year->title(), 'ends_on' => $year->end()->toDateString()],
            'years' => $this->years->choices(),
            'can' => [
                'keep' => $this->access->canKeepBooks($user) && ! $closed,
                'close' => $this->access->canKeepBooks($user) && ! $closed,
                'sign_off' => $this->access->canSignOff($user) && $closed && $record->signed_off_at === null && $record->closed_by !== $user->id,
            ],
            'checklist' => array_map(fn (array $c) => ['label' => $c['label'], 'done' => $c['done']], $this->yearEnd->checklist($year)),
            'status' => [
                'closed_at' => $record?->closed_at?->toIso8601String(),
                'closed_by' => $record?->closer?->name,
                'signed_off_at' => $record?->signed_off_at?->toIso8601String(),
                'signed_off_by' => $record?->signer?->name,
            ],
            'results' => collect($results)->map(fn (int $cents, string $id) => ['fund' => $funds[$id] ?? 'Fund', 'cents' => $cents])
                ->filter(fn (array $r) => $r['cents'] !== 0)->values()->all(),
            'adjustments' => $this->yearEnd->adjustments($year)->map(function (JournalEntry $e): array {
                /** @var JournalLine $result */
                $result = $e->lines->firstOrFail(fn (JournalLine $l) => $l->account->group->needsFund());
                $bill = $result->account->group === AccountGroup::Expenditure;

                return [
                    'id' => $e->id,
                    'number' => $e->number,
                    'type' => $bill ? 'bill_owed' : 'owed_to_us',
                    'description' => $result->memo ?? $e->description,
                    'counterparty' => $e->counterparty,
                    'account' => $result->account->name,
                    'fund' => $result->fund === null || $result->fund->isGeneral() ? null : $result->fund->name,
                    'amount_cents' => abs($result->amount_cents),
                    'taken_out' => $e->reversal?->number,
                    'withdrawn' => $e->reversal !== null && $e->reversal->entered_on->equalTo($e->entered_on),
                ];
            })->values()->all(),
            'expense_accounts' => array_values(array_filter($choices['pay_accounts'], fn (array $a) => $a['group'] === AccountGroup::Expenditure->value)),
            'income_accounts' => array_values(array_filter($choices['receive_accounts'], fn (array $a) => $a['group'] === AccountGroup::Income->value)),
            'funds' => $choices['funds'],
            'events' => $choices['events'],
        ];
    }
}
