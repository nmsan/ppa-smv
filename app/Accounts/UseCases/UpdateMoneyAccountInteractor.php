<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\MoneyAccountRequest;
use App\IAM\Entities\Models\User;

/** Renames a money account, changes its details or who holds it, or retires it. Its kind and its history stay as they were. */
final readonly class UpdateMoneyAccountInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $accountId, MoneyAccountRequest $request): LedgerAccount
    {
        $this->access->ensureCanKeepBooks($user);
        $account = LedgerAccount::query()->find($accountId);
        if ($account === null || ! $account->isMoney()) {
            throw AccountsException::accountNotFound();
        }
        $name = trim($request->name);
        if ($name === '') {
            throw AccountsException::needsName();
        }
        if (LedgerAccount::query()->where('name', $name)->whereKeyNot($account->id)->exists()) {
            throw AccountsException::nameTaken($name);
        }
        if ($request->holderId !== null && ! User::query()->whereKey($request->holderId)->exists()) {
            throw AccountsException::holderNotFound();
        }

        $account->name = $name;
        $account->details = $request->details;
        $account->holder_id = $account->isCash() ? $request->holderId : null;
        $account->active = $request->active;
        $account->save();

        return $account;
    }
}
