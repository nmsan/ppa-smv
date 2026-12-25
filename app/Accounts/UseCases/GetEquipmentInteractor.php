<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\UseCases\Requests\DisposalRequest;
use App\IAM\Entities\Models\User;

/** The equipment register: what the association owns, who has it, and what is on the balance sheet. */
final readonly class GetEquipmentInteractor
{
    public function __construct(private AccountsAccess $access, private OwnBalances $balances, private Pickers $pickers, private Books $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $items = EquipmentItem::query()->orderByRaw('disposed_on is not null')->orderBy('name')->get();
        $book = $this->balances->forAll($items);
        $limit = config('accounts.equipment_limit');
        $choices = $this->pickers->all();

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user)],
            'opens_on' => $this->books->opening()?->entered_on->toDateString(),
            'items' => $items->map(fn (EquipmentItem $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'description' => $i->description,
                'serial_number' => $i->serial_number,
                'acquired_on' => $i->acquired_on?->toDateString(),
                'cost_cents' => $i->cost_cents,
                'on_books' => $i->on_books,
                'book_cents' => $i->on_books ? $book[$i->id] : null,
                'holder' => $i->holder,
                'location' => $i->location,
                'disposed_on' => $i->disposed_on?->toDateString(),
                'disposal_note' => $i->disposal_note,
            ])->values()->all(),
            'on_books_cents' => (int) $items->filter(fn (EquipmentItem $i) => $i->on_books)->sum(fn (EquipmentItem $i) => $book[$i->id]),
            'opening_unclaimed_cents' => $this->balances->unclaimedOpening(EquipmentItem::class),
            'limit_cents' => $limit === null ? null : (int) $limit * 100,
            'disposal_kinds' => collect(DisposalRequest::HOW)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'money_accounts' => $choices['money_accounts'],
            'today' => $choices['today'],
        ];
    }
}
