<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** The events this person looks after, soonest first, with what has sold. */
final readonly class ListEventsInteractor
{
    public function __construct(private EventAccess $access) {}

    /** @return array{events: list<array<string, mixed>>, can: array{create: bool}} */
    public function execute(User $user): array
    {
        if (! $this->access->canSeeEvents($user)) {
            throw EventsException::notYourEvent();
        }

        $events = $this->access->eventsShownTo($user)->orderByDesc('starts_at')->get();
        $sold = DB::table('tickets')->whereIn('event_id', $events->modelKeys())->whereNull('cancelled_at')
            ->groupBy('event_id')->selectRaw('event_id, count(*) as people, sum(price_cents) as income')->get()->keyBy('event_id');

        return [
            'events' => $events->map(fn (Event $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'venue' => $e->venue,
                'starts_at' => $e->starts_at->format('Y-m-d H:i'),
                'status' => $e->status->value,
                'capacity' => $e->capacity,
                'people_sold' => (int) ($sold[$e->id]->people ?? 0),
                'income_cents' => (int) ($sold[$e->id]->income ?? 0),
            ])->values()->all(),
            'can' => ['create' => $this->access->canCreateEvents($user)],
        ];
    }
}
