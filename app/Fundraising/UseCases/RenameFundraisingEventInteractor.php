<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\Requests\RenameFundraisingEventRequest;
use App\IAM\Entities\Models\User;

/** Corrects an event's name or date. Every contribution to it follows. */
final readonly class RenameFundraisingEventInteractor
{
    use RequiresTreasurer;

    public function execute(User $user, string $eventId, RenameFundraisingEventRequest $request): FundraisingEvent
    {
        $this->authorise($user);
        $event = FundraisingEvent::query()->find($eventId) ?? throw FundraisingException::eventNotFound();

        if (FundraisingEvent::query()->named($request->name)->whereKeyNot($event->id)->exists()) {
            throw FundraisingException::eventExists($request->name);
        }

        $event->update(['name' => $request->name, 'held_on' => $request->heldOn]);

        return $event;
    }
}
