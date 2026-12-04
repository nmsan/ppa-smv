<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;

/** What the secretary's edit form shows. The NIC itself is never sent, only whether one is on file. */
final readonly class GetMemberForCorrectionInteractor
{
    public function __construct(private BatchAccess $access) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $memberId): array
    {
        if (! $this->access->canEditMembers($user)) {
            throw MembershipException::onlySecretaryEdits();
        }

        $m = Member::query()->find($memberId) ?? throw MembershipException::memberNotFound();

        return [
            'id' => $m->id,
            'number' => $m->membership_number,
            'status' => $m->status->value,
            'full_name' => $m->full_name,
            'email' => $m->email,
            'phone' => $m->phone,
            'whatsapp' => $m->whatsapp,
            'has_nic' => $m->nic !== null,
            'ol_year' => $m->ol_year,
            'al_year' => $m->al_year,
            'country' => $m->country,
            'gender' => $m->gender,
            'admission_number' => $m->admission_number,
            'category' => $m->category->value,
            'linked_account' => $m->user_id !== null,
        ];
    }
}
