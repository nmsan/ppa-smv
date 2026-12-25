<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Which money account a payment recorded elsewhere in the platform went to.
 * The forms suggest one: cash goes to the person recording it, a transfer
 * or cheque to the bank. Everyone who takes cash gets their own cash account
 * the first time, so what each person holds is always known. Only the
 * treasurer may put money in someone else's account.
 */
final readonly class MoneyAccounts
{
    /** Stands for "my own cash" before the account exists; it is made on first use. */
    public const OWN_CASH = 'own-cash';

    public function __construct(private AccountsAccess $access) {}

    /** @return list<array{id: string, name: string, kind: string}> */
    public function choicesFor(User $user): array
    {
        $own = $this->existingOwnCash($user);
        $accounts = $this->access->canKeepBooks($user)
            ? LedgerAccount::query()->active()->inGroup(AccountGroup::Money)->whereIn('kind', [MoneyKind::Bank, MoneyKind::Cash])->get()
            : LedgerAccount::query()->active()->inGroup(AccountGroup::Money)->where('kind', MoneyKind::Bank)->get()->concat($own === null ? [] : [$own]);

        $choices = $accounts->map(fn (LedgerAccount $a) => ['id' => $a->id, 'name' => $a->name, 'kind' => $a->kind->value])->values()->all();
        if ($own === null && ! $this->isTreasurer($user)) {
            $choices[] = ['id' => self::OWN_CASH, 'name' => $this->ownCashName($user), 'kind' => MoneyKind::Cash->value];
        }

        return $choices;
    }

    /**
     * The suggestion for each way of paying, by the payment method's value
     * (cash, bank_transfer, cheque, other).
     *
     * @return array<string, string>
     */
    public function defaultsFor(User $user): array
    {
        $cash = $this->isTreasurer($user) ? LedgerAccount::byCode('cash-treasurer')->id : ($this->existingOwnCash($user)?->id ?? self::OWN_CASH);
        $bank = $this->firstBank()?->id ?? $cash;

        return ['cash' => $cash, 'other' => $cash, 'bank_transfer' => $bank, 'cheque' => $bank];
    }

    /** The account chosen on a form, or the suggestion when none was chosen. */
    public function resolve(User $user, ?string $chosen, string $method, string $field = 'money_account_id'): LedgerAccount
    {
        $chosen = $chosen === null || trim($chosen) === '' ? $this->defaultsFor($user)[$method] ?? $this->defaultsFor($user)['cash'] : $chosen;
        if ($chosen === self::OWN_CASH) {
            return $this->ownCash($user);
        }

        $account = LedgerAccount::query()->find($chosen);
        if ($account === null || ! $account->isMoney() || ! in_array($account->kind, [MoneyKind::Bank, MoneyKind::Cash], true)) {
            throw AccountsException::notMoneyAccount($field);
        }
        if (! $account->active) {
            throw AccountsException::accountInactive($field, $account->name);
        }
        if (! $this->access->canKeepBooks($user) && $account->kind !== MoneyKind::Bank && $account->holder_id !== $user->id) {
            throw AccountsException::accountNotYours($field);
        }

        return $account;
    }

    /** The person's own cash account, made the first time they take cash. The treasurer's is the main cash account. */
    public function ownCash(User $user): LedgerAccount
    {
        if ($this->isTreasurer($user)) {
            return LedgerAccount::byCode('cash-treasurer');
        }

        return $this->existingOwnCash($user) ?? LedgerAccount::query()->create([
            'code' => 'cash-'.Str::lower((string) Str::ulid()),
            'name' => $this->uniqueName($this->ownCashName($user)),
            'group' => AccountGroup::Money,
            'kind' => MoneyKind::Cash,
            'holder_id' => $user->id,
            'active' => true,
            'position' => (int) LedgerAccount::query()->where('group', AccountGroup::Money)->max('position') + 1,
        ]);
    }

    /** @return Collection<int, LedgerAccount> */
    public function heldBy(User $user): Collection
    {
        $held = LedgerAccount::query()->inGroup(AccountGroup::Money)->where('kind', MoneyKind::Cash)->where('holder_id', $user->id)->get();

        return $this->isTreasurer($user) ? $held->prepend(LedgerAccount::byCode('cash-treasurer')) : $held;
    }

    private function existingOwnCash(User $user): ?LedgerAccount
    {
        return LedgerAccount::query()->inGroup(AccountGroup::Money)->where('kind', MoneyKind::Cash)
            ->where('holder_id', $user->id)->where('active', true)->orderBy('created_at')->first();
    }

    private function firstBank(): ?LedgerAccount
    {
        return LedgerAccount::query()->active()->inGroup(AccountGroup::Money)->where('kind', MoneyKind::Bank)->first();
    }

    private function isTreasurer(User $user): bool
    {
        return $this->access->canKeepBooks($user);
    }

    private function ownCashName(User $user): string
    {
        return 'Cash – '.$user->name;
    }

    private function uniqueName(string $name): string
    {
        $candidate = $name;
        for ($n = 2; LedgerAccount::query()->where('name', $candidate)->exists(); $n++) {
            $candidate = "{$name} ({$n})";
        }

        return $candidate;
    }
}
