<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Events\Entities\Models\Event;
use App\Events\UseCases\EventAccess;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;

/**
 * Who may do what with the books. The treasurer (and a super admin) keeps
 * them; the finance reviewer sees everything and signs off, but enters
 * nothing, so no one person both records and approves. Whoever manages an
 * event may see that event's fund.
 */
final readonly class AccountsAccess
{
    public function __construct(private EventAccess $events) {}

    public function canSeeBooks(User $user): bool
    {
        return $user->holds(Role::SuperAdmin, Role::Treasurer, Role::FinanceReviewer);
    }

    public function canKeepBooks(User $user): bool
    {
        return $user->holds(Role::SuperAdmin, Role::Treasurer);
    }

    /** Committee members read the reports and statements, not the books behind them. */
    public function canSeeReports(User $user): bool
    {
        return $this->canSeeBooks($user) || $user->holds(Role::CommitteeMember);
    }

    public function canSignOff(User $user): bool
    {
        return $user->holds(Role::FinanceReviewer);
    }

    public function canSeeEventFund(User $user, Event $event): bool
    {
        return $this->canSeeBooks($user) || $this->events->canManage($user, $event);
    }

    public function ensureCanSeeBooks(User $user): void
    {
        if (! $this->canSeeBooks($user)) {
            throw AccountsException::cannotSeeBooks();
        }
    }

    public function ensureCanKeepBooks(User $user): void
    {
        if (! $this->canKeepBooks($user)) {
            throw AccountsException::onlyBookkeepers();
        }
    }

    public function ensureCanSeeReports(User $user): void
    {
        if (! $this->canSeeReports($user)) {
            throw AccountsException::cannotSeeBooks();
        }
    }
}
