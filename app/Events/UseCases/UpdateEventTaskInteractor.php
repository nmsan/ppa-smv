<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsCommitteeWork;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\EventTaskRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Changes a task's title, details, date, priority or person. A new person is told. */
final readonly class UpdateEventTaskInteractor
{
    use FindsCommitteeWork, FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventNotices $notices) {}

    public function execute(User $user, string $eventId, string $taskId, EventTaskRequest $request): EventTask
    {
        [$task, $newPerson] = DB::transaction(function () use ($user, $eventId, $taskId, $request): array {
            $event = $this->managedEvent($user, $eventId);
            $event->ensureNotOver();
            $task = $this->eventTask($event, $taskId, lock: true);

            $before = $task->assignee_id;
            $task->fill([
                'title' => $request->title,
                'details' => $request->details,
                'assignee_id' => $request->assigneeId === $before ? $before : $this->assignable($event, $request->assigneeId)?->id,
                'due_on' => $request->dueOn(),
                'priority' => $request->priority,
            ])->save();

            return [$task, $task->assignee_id !== null && $task->assignee_id !== $before];
        });

        if ($newPerson && ! $task->isDone()) {
            $this->notices->taskAssigned($task);
        }

        return $task;
    }
}
