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
use App\Fundraising\Entities\Models\Supporter;

/**
 * Turns what a form sent (account ids, fund or event ids, typed amounts) into
 * the accounts, funds and cents the Ledger posts. A line for an event goes to
 * the event's fund, made on the spot if this is its first money; a line with
 * no fund goes to the general fund.
 */
final class LineResolver
{
    /** Accounts kept one record at a time (who lent it, which supplier holds it, which camera), with the page that keeps them. */
    public const OWN_PAGES = ['loans-received' => 'Loans', 'advances-paid' => 'Advances', 'equipment' => 'Equipment'];

    /**
     * @param  list<AccountGroup>  $allowed
     * @param  list<string>  $ownPageAccountsAllowed  codes from OWN_PAGES this form may still use (a loan on the Receive form)
     */
    public function account(string $id, array $allowed, array $ownPageAccountsAllowed = []): LedgerAccount
    {
        $account = LedgerAccount::query()->find($id) ?? throw AccountsException::accountNotFound();
        if (! in_array($account->group, $allowed, true)) {
            throw AccountsException::accountNotAllowedHere($account->name);
        }
        if (isset(self::OWN_PAGES[$account->code]) && ! in_array($account->code, $ownPageAccountsAllowed, true)) {
            throw AccountsException::keptOnItsOwnPage($account->name, self::OWN_PAGES[$account->code]);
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

    public function supporter(?string $id): ?Supporter
    {
        return $id === null ? null : (Supporter::query()->find($id) ?? throw AccountsException::supporterNotFound());
    }

    /** What a loan, advance or gift is for: an event's fund, a fund chosen, or the general fund. */
    public function purpose(?string $fundId, ?string $eventId): Fund
    {
        $fund = $this->fund(LedgerAccount::byCode('donations'), $fundId, $eventId);
        if ($fund === null || $fund->isClosed()) {
            throw AccountsException::fundNotAllowed();
        }

        return $fund;
    }
}
