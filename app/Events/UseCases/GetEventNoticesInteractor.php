<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\EventNotice;
use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Collection;

/**
 * Everything the app has told people about one event, newest first: one row
 * per notice with how many it reached and who it did not, so someone can
 * phone them. Also how many members an announcement would reach now.
 */
final readonly class GetEventNoticesInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header, private EventAudience $audience) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);
        $header = $this->header->for($user, $event);

        /** @var Collection<int, EventNotice> $rows */
        $rows = EventNotice::query()->where('event_id', $event->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        // Announcements are one notice per audience; everything else per kind and batch.
        $groups = $rows->groupBy(fn (EventNotice $n) => $n->kind.'|'.$n->batch);

        $tasks = EventTask::query()->whereIn('id', $rows->whereIn('kind', [EventNotice::TASK_ASSIGNED, EventNotice::TASK_DUE, EventNotice::TASK_OVERDUE])
            ->map(fn (EventNotice $n) => (string) strtok($n->batch, '|'))->unique()->values())->pluck('title', 'id');
        $expenses = EventExpense::query()->whereIn('id', $rows->where('kind', EventNotice::EXPENSE_TO_VERIFY)->pluck('batch')->unique()->values())
            ->pluck('description', 'id');
        $thanked = Contribution::query()->whereIn('id', $rows->where('kind', EventNotice::THANKS)->pluck('batch')->unique()->values())
            ->with('supporter:id,name')->get()->mapWithKeys(fn (Contribution $c) => [$c->id => $c->supporter?->name]);

        $announced = $rows->where('kind', EventNotice::ANNOUNCED);

        return [
            ...$header,
            'notices' => $groups->map(function (Collection $group) use ($tasks, $expenses, $thanked): array {
                /** @var EventNotice $first */
                $first = $group->first();
                $taskTitle = $tasks[(string) strtok($first->batch, '|')] ?? 'a task';

                return [
                    'key' => $first->kind.'|'.$first->batch,
                    'kind' => $first->kind,
                    'title' => match ($first->kind) {
                        EventNotice::CANCELLED => 'Cancellation notice',
                        EventNotice::RESCHEDULED => 'Change of date or venue',
                        EventNotice::ANNOUNCED => str_starts_with($first->batch, 'batch:')
                            ? 'Tickets on sale: announced to the '.substr($first->batch, 6).' batch'
                            : 'Tickets on sale: announced to all members',
                        EventNotice::REMINDER => $first->batch === 'today' ? 'Reminder on the day' : 'Reminder two days before',
                        EventNotice::TASK_ASSIGNED => 'Task given: '.$taskTitle,
                        EventNotice::TASK_DUE => 'Due tomorrow: '.$taskTitle,
                        EventNotice::TASK_OVERDUE => 'Overdue: '.$taskTitle,
                        EventNotice::THANKS => 'Thank-you to '.($thanked[$first->batch] ?? 'a supporter'),
                        EventNotice::EXPENSE_TO_VERIFY => 'Expense to verify: '.($expenses[$first->batch] ?? 'an expense'),
                        default => ucfirst(str_replace('_', ' ', $first->kind)),
                    },
                    'at' => $first->created_at->format('Y-m-d H:i'),
                    'sent' => $group->whereNotNull('sent_at')->count(),
                    'to' => $group->count() === 1 ? $first->recipient_name : null,
                    'failed' => $group->whereNull('sent_at')->sortBy('recipient_name')->map(fn (EventNotice $n) => [
                        'name' => $n->recipient_name,
                        'email' => $n->recipient_email,
                        'phone' => $n->recipient_phone,
                        'reason' => $n->failed_reason,
                    ])->values()->all(),
                ];
            })->values()->all(),
            'announce' => $header['can']['announce'] ? [
                ...$this->audience->counts($event),
                'already' => $announced->whereNotNull('sent_at')->count(),
            ] : null,
        ];
    }
}
