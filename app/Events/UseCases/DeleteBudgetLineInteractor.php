<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventMoney;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;

/** Takes a line out of the budget. It is a plan, not money, so it can go; the activity log keeps it. */
final readonly class DeleteBudgetLineInteractor
{
    use FindsEventMoney, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $lineId): void
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();
        $this->budgetLine($event, $lineId)->delete();
    }
}
