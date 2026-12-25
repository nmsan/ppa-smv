<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Concerns;

use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\IAM\Entities\Models\User;

/**
 * Who receives a handover: the holder of the cash account it goes to; the
 * treasurer for the main cash account and for the bank (they see it on the
 * statement). Needs $this->access.
 */
trait ReceivesHandovers
{
    private function receives(User $user, LedgerAccount $to): bool
    {
        if ($to->kind === MoneyKind::Cash && $to->holder_id !== null) {
            return $to->holder_id === $user->id;
        }

        return $this->access->canKeepBooks($user);
    }

    private function involved(User $user, CashHandover $handover): bool
    {
        return $handover->started_by === $user->id || $this->receives($user, $handover->to);
    }
}
