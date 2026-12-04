<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\UseCases\Concerns\FindsCommitteeWork;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\CommitteeResponsibilityRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Changes what someone on the committee looks after, or makes them the coordinator (the event has one at most). */
final readonly class ChangeCommitteeResponsibilityInteractor
{
    use FindsCommitteeWork, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $committeeMemberId, CommitteeResponsibilityRequest $request): EventCommitteeMember
    {
        return DB::transaction(function () use ($user, $eventId, $committeeMemberId, $request): EventCommitteeMember {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->ensureNotOver();
            $row = $this->committeeRow($event, $committeeMemberId);
            if (! $row->isCurrent()) {
                throw EventsException::committeeMemberNotFound();
            }

            if ($request->isCoordinator) {
                $event->committee()->whereKeyNot($row->id)->where('is_coordinator', true)->update(['is_coordinator' => false]);
            }
            $row->fill(['responsibility' => $request->responsibility, 'is_coordinator' => $request->isCoordinator])->save();

            return $row;
        });
    }
}
