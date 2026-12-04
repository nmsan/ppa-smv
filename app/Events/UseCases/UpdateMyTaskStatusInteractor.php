<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\TaskStatusRequest;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A committee member moves their own task to doing or done from their
 * membership page, or back to to-do (the Undo after ticking it). Only tasks
 * given to them, on a committee they are still on, of an event not over.
 */
final readonly class UpdateMyTaskStatusInteractor
{
    public function execute(User $user, string $taskId, TaskStatusRequest $request): EventTask
    {
        return DB::transaction(function () use ($user, $taskId, $request): EventTask {
            $task = EventTask::query()->with(['assignee', 'event'])->lockForUpdate()->find($taskId) ?? throw EventsException::taskNotFound();
            // Their own record, whatever its standing: a lapsed fee does not take away work already given.
            $member = Member::query()->where('user_id', $user->id)->first();
            if ($member === null || $task->assignee === null || ! $task->assignee->isCurrent() || $task->assignee->member_id !== $member->id) {
                throw EventsException::notYourTask();
            }
            $task->event->ensureNotOver();

            $task->moveTo($request->status, $user, CarbonImmutable::now());
            $task->save();

            return $task;
        });
    }
}
