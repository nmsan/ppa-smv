<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventScheduleItem;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;

/** The Run sheet tab: what happens when on the day, and who looks after each part. */
final readonly class GetRunSheetInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header, private RunSheet $runSheet) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);

        return [
            ...$this->header->for($user, $event),
            'items' => array_map(fn (EventScheduleItem $item) => [
                'id' => $item->id,
                'starts_at' => $item->starts_at,
                'ends_at' => $item->ends_at,
                'title' => $item->title,
                'notes' => $item->notes,
                'lead' => $item->lead === null ? null : [
                    'id' => $item->lead->id,
                    'name' => $item->lead->member->full_name,
                    'current' => $item->lead->isCurrent(),
                ],
            ], $this->runSheet->items($event)),
            'committee' => EventCommitteeMember::query()->where('event_id', $event->id)->current()->with('member:id,full_name')->get()
                ->map(fn (EventCommitteeMember $c) => ['id' => $c->id, 'name' => $c->member->full_name, 'responsibility' => $c->responsibility])
                ->sortBy('name')->values()->all(),
        ];
    }
}
