<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\CommitteeMemberRequest;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use Illuminate\Support\Facades\DB;

/**
 * Puts a current member on an event's committee. They need no login: tasks
 * can still be given to them, and they see them online once they claim their
 * account. Someone removed earlier comes back on their old row, so their past
 * tasks stay with them. Naming a new coordinator replaces the old one.
 */
final readonly class AddCommitteeMemberInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, CommitteeMemberRequest $request): EventCommitteeMember
    {
        return DB::transaction(function () use ($user, $eventId, $request): EventCommitteeMember {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->ensureNotOver();

            $member = Member::query()->current()->find($request->memberId) ?? throw EventsException::memberNotFound();

            $row = EventCommitteeMember::query()->where(['event_id' => $event->id, 'member_id' => $member->id])->first();
            if ($row?->isCurrent()) {
                throw EventsException::alreadyOnCommittee($member->full_name);
            }

            if ($request->isCoordinator) {
                $event->committee()->where('is_coordinator', true)->update(['is_coordinator' => false]);
            }

            $row ??= new EventCommitteeMember(['event_id' => $event->id, 'member_id' => $member->id]);
            $row->fill([
                'responsibility' => $request->responsibility,
                'is_coordinator' => $request->isCoordinator,
                'added_by' => $user->id,
                'removed_at' => null,
            ])->save();

            return $row;
        });
    }
}
