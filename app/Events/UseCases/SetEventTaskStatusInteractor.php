<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsCommitteeWork;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\TaskStatusRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Ticks a task off (or reopens it) from the event's Tasks tab, for whoever manages the event. */
final readonly class SetEventTaskStatusInteractor
{
    use FindsCommitteeWork, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $taskId, TaskStatusRequest $request): EventTask
    {
        return DB::transaction(function () use ($user, $eventId, $taskId, $request): EventTask {
            $event = $this->managedEvent($user, $eventId);
            $event->ensureNotOver();
            $task = $this->eventTask($event, $taskId, lock: true);
            $task->moveTo($request->status, $user, CarbonImmutable::now());
            $task->save();

            return $task;
        });
    }
}
