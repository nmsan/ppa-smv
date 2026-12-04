<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsCommitteeWork;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\AssignEventTaskRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Gives a task to someone on the committee, or takes it back. The new person is told. */
final readonly class AssignEventTaskInteractor
{
    use FindsCommitteeWork, FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventNotices $notices) {}

    public function execute(User $user, string $eventId, string $taskId, AssignEventTaskRequest $request): EventTask
    {
        [$task, $changed] = DB::transaction(function () use ($user, $eventId, $taskId, $request): array {
            $event = $this->managedEvent($user, $eventId);
            $event->ensureNotOver();
            $task = $this->eventTask($event, $taskId, lock: true);
            if ($task->assignee_id === $request->assigneeId) {
                return [$task, false];
            }

            $task->assignee_id = $this->assignable($event, $request->assigneeId)?->id;
            $task->save();

            return [$task, true];
        });

        if ($changed && $task->assignee_id !== null && ! $task->isDone()) {
            $this->notices->taskAssigned($task);
        }

        return $task;
    }
}
