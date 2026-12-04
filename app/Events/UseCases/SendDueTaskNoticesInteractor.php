<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\EventTask;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The daily reminders: a task due tomorrow, and a task past its date and not
 * done. Each is sent once per due date, so running it twice in a day, or
 * every day while a task stays overdue, does not repeat it; moving the date
 * starts again. Tasks of events that are over, and tasks given to nobody, are skipped.
 */
final readonly class SendDueTaskNoticesInteractor
{
    public function __construct(private EventNotices $notices) {}

    /** @return array{due: int, overdue: int} */
    public function execute(): array
    {
        $today = CarbonImmutable::today();
        $base = fn () => EventTask::query()->open()->whereNotNull('assignee_id')
            ->whereHas('assignee', fn (Builder $q) => $q->whereNull('removed_at'))
            ->whereHas('event', fn (Builder $q) => $q->whereNotIn('status', [EventStatus::Held->value, EventStatus::Cancelled->value]))
            ->with(['assignee.member', 'event']);

        $due = $base()->whereDate('due_on', $today->addDay()->toDateString())->get();
        foreach ($due as $task) {
            $this->notices->taskDueTomorrow($task);
        }

        $overdue = $base()->whereDate('due_on', '<', $today->toDateString())->get();
        foreach ($overdue as $task) {
            $this->notices->taskOverdue($task);
        }

        return ['due' => $due->count(), 'overdue' => $overdue->count()];
    }
}
