<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Concerns;

use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Exceptions\AccountsException;

trait FindsBank
{
    private function bank(string $id): LedgerAccount
    {
        $account = LedgerAccount::query()->find($id);
        if ($account === null || $account->kind !== MoneyKind::Bank) {
            throw AccountsException::statementsOnlyForBank();
        }

        return $account;
    }
}
