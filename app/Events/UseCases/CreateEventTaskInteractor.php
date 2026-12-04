<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsCommitteeWork;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\EventTaskRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Adds a piece of work to an event. If it goes to someone straight away, they are told. */
final readonly class CreateEventTaskInteractor
{
    use FindsCommitteeWork, FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventNotices $notices) {}

    public function execute(User $user, string $eventId, EventTaskRequest $request): EventTask
    {
        $task = DB::transaction(function () use ($user, $eventId, $request): EventTask {
            $event = $this->managedEvent($user, $eventId);
            $event->ensureNotOver();

            $task = new EventTask([
                'event_id' => $event->id,
                'title' => $request->title,
                'details' => $request->details,
                'assignee_id' => $this->assignable($event, $request->assigneeId)?->id,
                'due_on' => $request->dueOn(),
                'priority' => $request->priority,
                'created_by' => $user->id,
            ]);
            $task->save();

            return $task;
        });

        if ($task->assignee_id !== null) {
            $this->notices->taskAssigned($task);
        }

        return $task;
    }
}
