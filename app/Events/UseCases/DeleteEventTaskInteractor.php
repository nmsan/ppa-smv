<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsCommitteeWork;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Removes a task added by mistake. A done task is a record of who did the work, so it stays. */
final readonly class DeleteEventTaskInteractor
{
    use FindsCommitteeWork, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $taskId): EventTask
    {
        return DB::transaction(function () use ($user, $eventId, $taskId): EventTask {
            $event = $this->managedEvent($user, $eventId);
            $event->ensureNotOver();
            $task = $this->eventTask($event, $taskId, lock: true);
            if ($task->isDone()) {
                throw EventsException::doneTaskStays();
            }
            $task->delete();

            return $task;
        });
    }
}
