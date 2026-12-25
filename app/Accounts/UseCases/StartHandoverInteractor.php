<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\HandoverRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** A collector says they handed cash over. Nothing moves in the books until the receiver confirms it. */
final readonly class StartHandoverInteractor
{
    public function __construct(private MoneyAccounts $money, private CashHoldings $holdings, private Books $books) {}

    public function execute(User $user, HandoverRequest $request): CashHandover
    {
        return DB::transaction(function () use ($user, $request): CashHandover {
            $from = $this->money->heldBy($user)->firstWhere('id', $request->fromAccountId) ?? throw AccountsException::notYourCash();
            $from = LedgerAccount::query()->lockForUpdate()->findOrFail($from->id);
            $to = LedgerAccount::query()->find($request->toAccountId);
            if ($to === null || ! $to->isMoney() || ! in_array($to->kind, [MoneyKind::Bank, MoneyKind::Cash], true)) {
                throw AccountsException::notMoneyAccount('to_account_id');
            }
            if (! $to->active) {
                throw AccountsException::accountInactive('to_account_id', $to->name);
            }
            if ($to->is($from)) {
                throw AccountsException::handToSameAccount();
            }
            $cents = $request->cents();
            if ($cents <= 0) {
                throw AccountsException::lineNeedsAmount();
            }
            $free = $this->books->balance($from) - $this->holdings->pendingOut($from);
            if ($cents > $free) {
                throw AccountsException::handoverMoreThanHeld(Money::fromCents(max(0, $free))->format());
            }

            return CashHandover::query()->create([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount_cents' => $cents,
                'handed_on' => $request->handedOn()->toDateString(),
                'note' => $request->note,
                'started_by' => $user->id,
            ]);
        });
    }
}
