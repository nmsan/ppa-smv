<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventBudgetLine;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\BudgetLineRequest;
use App\IAM\Entities\Models\User;

/** Adds a line to an event's budget: money it expects to bring in or spend (BR-06). */
final readonly class AddBudgetLineInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, BudgetLineRequest $request): EventBudgetLine
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();

        $line = new EventBudgetLine([
            'event_id' => $event->id,
            'kind' => $request->kind,
            'category' => $request->category,
            'description' => $request->description,
            'estimated_cents' => $request->amount()->cents,
            'created_by' => $user->id,
        ]);
        $line->save();

        return $line;
    }
}
