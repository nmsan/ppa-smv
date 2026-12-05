<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketType;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Starts next year's event from this one: a draft with the same details,
 * ticket types and admins, and no sales. Artwork is not copied, because
 * replacing one event's artwork deletes the old file. The date is kept for
 * the organisers to change: sales cannot open while it is in the past.
 */
final readonly class DuplicateEventInteractor
{
    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId): Event
    {
        if (! $this->access->canCreateEvents($user)) {
            throw EventsException::onlyTreasurer();
        }

        return DB::transaction(function () use ($user, $eventId): Event {
            $source = Event::query()->find($eventId) ?? throw EventsException::eventNotFound();

            $copy = Event::plan('Copy of '.$source->name, $source->starts_at, $source->venue, $source->description,
                null, $source->capacity, $user);
            $copy->classify($source->category, $source->visibility);
            $copy->save();

            foreach ($source->ticketTypes()->get() as $type) {
                $new = TicketType::define($copy, $type->name, $type->price(), $type->people, $type->quantity,
                    $type->members_only, $type->colour);
                $new->on_sale = $type->on_sale;
                $new->save();
            }
            $copy->admins()->sync($source->admins()->pluck('users.id')->all());

            return $copy;
        });
    }
}
