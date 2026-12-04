<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventBudgetLine;
use App\Events\UseCases\Concerns\FindsEventMoney;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\BudgetLineRequest;
use App\IAM\Entities\Models\User;

/** Changes a budget line while the event is being planned. The activity log keeps what it said before. */
final readonly class UpdateBudgetLineInteractor
{
    use FindsEventMoney, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $lineId, BudgetLineRequest $request): EventBudgetLine
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();
        $line = $this->budgetLine($event, $lineId);

        $line->fill([
            'kind' => $request->kind,
            'category' => $request->category,
            'description' => $request->description,
            'estimated_cents' => $request->amount()->cents,
        ])->save();

        return $line;
    }
}
