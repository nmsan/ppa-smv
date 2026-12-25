<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Concerns\ReceivesHandovers;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/**
 * A collector's own page: the association's cash they hold, how much of it
 * for more than 14 days, the handovers they started, and those waiting for
 * them to confirm. Open to anyone in the admin portal; it is empty for
 * someone who holds none.
 */
final readonly class GetMyCashInteractor
{
    use ReceivesHandovers;

    public function __construct(private AccountsAccess $access, private MoneyAccounts $money, private Books $books, private CashHoldings $holdings) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $mine = $this->money->heldBy($user);
        $mineIds = $mine->pluck('id')->all();

        $pending = CashHandover::query()->pending()->with(['from.holder:id,name', 'to', 'starter:id,name'])->latest()->get();
        $recent = CashHandover::query()->where(fn ($q) => $q->whereIn('from_account_id', $mineIds)->orWhereIn('to_account_id', $mineIds)->orWhere('started_by', $user->id))
            ->where(fn ($q) => $q->whereNotNull('confirmed_at')->orWhereNotNull('cancelled_at'))
            ->with(['from', 'to', 'entry:id,number'])->latest()->limit(10)->get();

        return [
            'books_open' => $this->books->opening() !== null,
            'accounts' => $mine->map(fn (LedgerAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'balance_cents' => $this->books->balance($a),
                'pending_out_cents' => $this->holdings->pendingOut($a),
                'held_too_long_cents' => $this->holdings->heldTooLong($a),
            ])->values()->all(),
            'hand_to' => LedgerAccount::query()->active()->inGroup(AccountGroup::Money)->whereIn('kind', [MoneyKind::Bank, MoneyKind::Cash])
                ->whereNotIn('id', $mineIds)->get()
                ->map(fn (LedgerAccount $a) => ['id' => $a->id, 'name' => $a->name, 'kind' => $a->kind->value])->values()->all(),
            'waiting_for_me' => $pending->filter(fn (CashHandover $h) => $h->started_by !== $user->id && $this->receives($user, $h->to))
                ->map($this->row(...))->values()->all(),
            'started_by_me' => $pending->filter(fn (CashHandover $h) => $h->started_by === $user->id)->map($this->row(...))->values()->all(),
            'recent' => $recent->map(fn (CashHandover $h) => [
                ...$this->row($h),
                'status' => $h->confirmed_at !== null ? 'confirmed' : 'cancelled',
                'entry_number' => $h->entry?->number,
            ])->values()->all(),
            'days' => CashHoldings::DAYS,
            'today' => CarbonImmutable::now()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function row(CashHandover $h): array
    {
        return [
            'id' => $h->id,
            'from' => $h->from->name,
            'to' => $h->to->name,
            'amount_cents' => $h->amount_cents,
            'handed_on' => $h->handed_on->toDateString(),
            'note' => $h->note,
            'started_by' => $h->starter?->name,
        ];
    }
}
