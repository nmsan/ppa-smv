<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPayment;
use App\Membership\UseCases\Exceptions\MembershipException;

/**
 * The treasurer's fees page: approved members an office bearer still has to
 * collect from, and the payments recorded most recently.
 */
final readonly class ListFeesToCollectInteractor
{
    /** @return array{awaiting: list<array<string, mixed>>, recent: list<array<string, mixed>>} */
    public function execute(User $user, ?string $search = null): array
    {
        if (! $user->holds(Role::Treasurer, Role::SuperAdmin)) {
            throw MembershipException::onlyTreasurer();
        }

        return ['awaiting' => $this->awaiting(trim((string) $search)), 'recent' => $this->recent()];
    }

    /**
     * Without a search, only people who joined through the platform: old
     * register records are also "approved" but mostly paid outside it. A search
     * finds anyone approved, so an office bearer can record a register member's fee.
     *
     * @return list<array<string, mixed>>
     */
    private function awaiting(string $search): array
    {
        return Member::query()
            ->where('status', MembershipStatus::Approved)
            ->when($search === '', fn ($q) => $q->whereIn('source', [Member::FROM_APPLICATION, Member::FROM_SECRETARY]))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', "%{$search}%")
                ->orWhere('membership_number', 'like', "%{$search}%")))
            ->orderBy('approved_at')
            ->orderBy('full_name')
            ->limit(100)
            ->get()
            ->map(fn (Member $m) => [
                'id' => $m->id,
                'name' => $m->full_name,
                'number' => $m->membership_number,
                'category' => $m->category->value,
                'fee_cents' => $m->fee_cents,
                'phone' => $m->phone,
                'email' => $m->email,
                'batch' => $m->batch_key,
                'approved_on' => $m->approved_at?->format('Y-m-d'),
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function recent(): array
    {
        return MembershipPayment::query()
            ->with(['member:id,full_name,membership_number', 'recorder:id,name'])
            ->orderByDesc('received_on')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (MembershipPayment $p) => [
                'id' => $p->id,
                'member' => $p->member?->full_name ?? '–',
                'number' => $p->member?->membership_number,
                'category' => $p->category->value,
                'amount_cents' => $p->amount_cents,
                'channel' => $p->channel->value,
                'received_on' => $p->received_on->format('Y-m-d'),
                'reference' => $p->reference,
                'recorded_by' => $p->recorder?->name,
            ])
            ->all();
    }
}
