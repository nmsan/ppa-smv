<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Events\Entities\Models\Event;
use App\Events\UseCases\Requests\MoneyInput;

/**
 * Turns what a form sent (account ids, fund or event ids, typed amounts) into
 * the accounts, funds and cents the Ledger posts. A line for an event goes to
 * the event's fund, made on the spot if this is its first money; a line with
 * no fund goes to the general fund.
 */
final class LineResolver
{
    /** @param  list<AccountGroup>  $allowed */
    public function account(string $id, array $allowed): LedgerAccount
    {
        $account = LedgerAccount::query()->find($id) ?? throw AccountsException::accountNotFound();
        if (! in_array($account->group, $allowed, true)) {
            throw AccountsException::accountNotAllowedHere($account->name);
        }
        if (! $account->active) {
            throw AccountsException::accountInactive('lines', $account->name);
        }

        return $account;
    }

    public function moneyAccount(string $id, string $field): LedgerAccount
    {
        $account = LedgerAccount::query()->find($id);
        if ($account === null || ! $account->isMoney()) {
            throw AccountsException::notMoneyAccount($field);
        }
        if (! $account->active) {
            throw AccountsException::accountInactive($field, $account->name);
        }

        return $account;
    }

    public function fund(LedgerAccount $account, ?string $fundId, ?string $eventId): ?Fund
    {
        if (! $account->group->needsFund()) {
            return null;
        }
        if ($eventId !== null && $eventId !== '') {
            $event = Event::query()->find($eventId) ?? throw AccountsException::eventNotFound();

            return Fund::forEvent($event);
        }
        if ($fundId !== null && $fundId !== '') {
            return Fund::query()->find($fundId) ?? throw AccountsException::fundNotFound();
        }

        return Fund::query()->where('kind', FundKind::General)->first() ?? throw AccountsException::generalFundRequired();
    }

    public function findFund(string $id): Fund
    {
        return Fund::query()->find($id) ?? throw AccountsException::fundNotFound();
    }

    public function cents(?string $typed): int
    {
        $cents = $typed === null || trim($typed) === '' ? 0 : MoneyInput::parse($typed)->cents;
        if ($cents <= 0) {
            throw AccountsException::lineNeedsAmount();
        }

        return $cents;
    }
}
