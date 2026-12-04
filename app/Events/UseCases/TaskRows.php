<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventTask;
use App\Events\Entities\TaskStatus;
use Carbon\CarbonImmutable;

/**
 * A task as the pages show it, with the group it falls in: volunteers think
 * in "what's next", so tasks are grouped by when they are due (overdue, this
 * week, later, no date) rather than by status, with done ones last.
 */
final class TaskRows
{
    /** @return array<string, mixed> */
    public function row(EventTask $task, CarbonImmutable $today): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'details' => $task->details,
            'assignee' => $task->assignee === null ? null : [
                'id' => $task->assignee->id,
                'name' => $task->assignee->member->full_name,
                'current' => $task->assignee->isCurrent(),
            ],
            'due_on' => $task->due_on?->toDateString(),
            'priority' => $task->priority->value,
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'done_at' => $task->done_at?->format('Y-m-d H:i'),
            'overdue' => $task->isOverdue($today),
            'group' => $this->group($task, $today),
        ];
    }

    private function group(EventTask $task, CarbonImmutable $today): string
    {
        return match (true) {
            $task->status === TaskStatus::Done => 'done',
            $task->due_on === null => 'no_date',
            $task->isOverdue($today) => 'overdue',
            $task->due_on->lte($today->addDays(7)) => 'this_week',
            default => 'later',
        };
    }

    /** Overdue first, then by due date (undated last), high priority before others on the same day. */
    public static function order(EventTask $a, EventTask $b): int
    {
        $rank = fn (EventTask $t) => [
            $t->status === TaskStatus::Done ? 1 : 0,
            $t->status === TaskStatus::Done ? -($t->done_at?->getTimestamp() ?? 0) : ($t->due_on?->getTimestamp() ?? PHP_INT_MAX),
            $t->priority->value === 'high' ? 0 : 1,
            $t->title,
        ];

        return $rank($a) <=> $rank($b);
    }
}
