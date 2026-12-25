<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\UseCases\Concerns\ReceivesHandovers;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** A handover entered by mistake, or one the receiver says never happened, is cancelled while it still waits. */
final readonly class CancelHandoverInteractor
{
    use ReceivesHandovers;

    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $handoverId): CashHandover
    {
        $handover = CashHandover::query()->with('to')->find($handoverId) ?? throw AccountsException::handoverNotFound();
        if (! $this->involved($user, $handover)) {
            throw AccountsException::handoverNotFound();
        }
        if (! $handover->isPending()) {
            throw AccountsException::handoverDone();
        }
        $handover->forceFill(['cancelled_at' => CarbonImmutable::now(), 'cancelled_by' => $user->id])->save();

        return $handover;
    }
}
