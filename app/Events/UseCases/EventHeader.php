<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/** What every tab of an event's workspace shows in its header, and what the viewer may do there. */
final readonly class EventHeader
{
    public function __construct(private EventAccess $access) {}

    /** @return array{event: array<string, mixed>, can: array<string, bool>} */
    public function for(User $user, Event $event): array
    {
        $now = CarbonImmutable::now();
        $over = $event->status->isOver();

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'venue' => $event->venue,
                'starts_at' => $event->starts_at->format('Y-m-d H:i'),
                'description' => $event->description,
                'status' => $event->status->value,
                'status_label' => $event->status->label(),
                'category' => $event->category->value,
                'category_label' => $event->category->label(),
                'visibility' => $event->visibility->value,
                'visibility_label' => $event->visibility->label(),
                'sales_close_at' => $event->sales_close_at?->format('Y-m-d H:i'),
                'capacity' => $event->capacity,
                'artwork_url' => $event->artwork_path === null ? null : Storage::disk('public')->url($event->artwork_path),
                'cancel_reason' => $event->cancel_reason,
                'cancelled_at' => $event->cancelled_at?->format('Y-m-d H:i'),
                'held_at' => $event->held_at?->format('Y-m-d H:i'),
            ],
            'can' => [
                'edit' => ! $over,
                'open_sales' => ! $over && $event->status !== EventStatus::OnSale,
                'close_sales' => $event->status === EventStatus::OnSale,
                'mark_held' => ($event->status === EventStatus::OnSale || $event->status === EventStatus::Closed) && $now >= $event->starts_at,
                'cancel' => ! $over && $this->access->canCancel($user),
                'duplicate' => $this->access->canCreateEvents($user),
                'appoint_admins' => $this->access->canCreateEvents($user),
                'void_sales' => $this->access->canVoidSales($user),
                'sell' => $event->status === EventStatus::OnSale,
                'announce' => $event->status === EventStatus::OnSale,
                // The committee and its tasks: kept as a record once the event is over.
                'organise' => ! $over,
                // The budget is a plan, so it stops changing once the event is over; bills still arrive after.
                'plan_budget' => ! $over,
                'verify_expenses' => $this->access->canVerifyExpenses($user),
            ],
        ];
    }
}
