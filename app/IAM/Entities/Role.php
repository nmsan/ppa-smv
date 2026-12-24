<?php

declare(strict_types=1);

namespace App\IAM\Entities;

enum Role: string
{
    case SuperAdmin = 'super-admin';
    case MembershipSecretary = 'membership-secretary';
    case BatchRepresentative = 'batch-representative';
    case Treasurer = 'treasurer';
    case ContentEditor = 'content-editor';
    case CommitteeMember = 'committee-member';
    /** Looks after the particular events they are appointed to (Events\UseCases\EventAccess). */
    case EventAdmin = 'event-admin';
    /** The second person on the books: signs off what the treasurer enters (Accounts\UseCases\AccountsAccess). */
    case FinanceReviewer = 'finance-reviewer';
    case Member = 'member';

    /**
     * Roles that work in the admin portal (dashboard and /admin pages).
     * Everyone else, ordinary members, applicants and committee members
     * without an office, uses the My account page on the public site.
     *
     * @return list<self>
     */
    public static function adminPortal(): array
    {
        return [self::SuperAdmin, self::MembershipSecretary, self::BatchRepresentative, self::Treasurer, self::ContentEditor, self::EventAdmin, self::FinanceReviewer];
    }

    /**
     * Not handed out on the Roles page: super admins are made from the command
     * line (user:create-admin, user:grant-role), and "member" comes with an
     * approved membership.
     *
     * @return list<string>
     */
    public static function hiddenFromRolesPage(): array
    {
        return [self::SuperAdmin->value, self::Member->value];
    }

    /**
     * Why a role on the Roles page cannot be changed there, or null when it can.
     * Event admins follow their event appointments (AppointEventAdminsInteractor);
     * changing the role by hand would leave the two out of step.
     */
    public static function appointedElsewhere(string $role): ?string
    {
        return match ($role) {
            self::EventAdmin->value => "Event admins are appointed on each event's page.",
            default => null,
        };
    }

    /** @return list<string> */
    public static function adminPortalNames(): array
    {
        return array_map(fn (self $role) => $role->value, self::adminPortal());
    }
}
