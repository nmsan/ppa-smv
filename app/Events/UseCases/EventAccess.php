<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who looks after which event. Super admins and the treasurer look after
 * every event. An event admin looks after only the events they were appointed
 * to, whatever event they ask for. Both the role and the appointment are
 * needed, so taking the role away is enough to stop someone.
 */
final class EventAccess
{
    public function seesAllEvents(User $user): bool
    {
        return $user->holds(Role::SuperAdmin, Role::Treasurer);
    }

    public function canSeeEvents(User $user): bool
    {
        return $this->seesAllEvents($user) || $user->holds(Role::EventAdmin);
    }

    /** Creating events and choosing their admins: otherwise an admin could hand themselves more events. */
    public function canCreateEvents(User $user): bool
    {
        return $this->seesAllEvents($user);
    }

    /** Ticket types, opening and closing sales, selling tickets. */
    public function canManage(User $user, Event $event): bool
    {
        if ($this->seesAllEvents($user)) {
            return true;
        }

        return $user->holds(Role::EventAdmin) && $event->admins()->whereKey($user->id)->exists();
    }

    /** Scanning tickets at the entrance: the committee helps at every event, besides those who manage it. */
    public function canWorkGate(User $user, Event $event): bool
    {
        return $user->holds(Role::CommitteeMember) || $this->canManage($user, $event);
    }

    /** Voiding moves money, so it stays with the treasurer, as with contributions. */
    public function canVoidSales(User $user): bool
    {
        return $this->seesAllEvents($user);
    }

    /** Cancelling leads to refunds, so it stays with the treasurer too. */
    public function canCancel(User $user): bool
    {
        return $this->seesAllEvents($user);
    }

    /** Refunding late online payments moves money too. */
    public function canRefund(User $user): bool
    {
        return $this->seesAllEvents($user);
    }

    /** Verifying expenses is the treasurer's check on the money spent (BR-010). */
    public function canVerifyExpenses(User $user): bool
    {
        return $this->seesAllEvents($user);
    }

    /** Voiding a sponsorship, donation or pledge moves money, as with contributions in Fundraising. */
    public function canVoidSupport(User $user): bool
    {
        return $this->seesAllEvents($user);
    }

    /** @return Builder<Event> */
    public function eventsShownTo(User $user): Builder
    {
        $query = Event::query();

        return match (true) {
            $this->seesAllEvents($user) => $query,
            $user->holds(Role::EventAdmin) => $query->whereHas('admins', fn (Builder $q) => $q->whereKey($user->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
