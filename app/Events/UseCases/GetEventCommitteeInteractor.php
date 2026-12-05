<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Committee tab: who is organising the event, the coordinator first,
 * with what they look after and how many tasks they have open. While adding
 * someone, the search finds current members by name, M-number or phone;
 * NICs are never searched or shown here.
 */
final readonly class GetEventCommitteeInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId, ?string $search = null): array
    {
        $event = $this->managedEvent($user, $eventId);
        $adminIds = $event->admins()->pluck('users.id')->all();

        $rows = EventCommitteeMember::query()->where('event_id', $event->id)->current()
            ->with('member')
            ->withCount(['tasks as open_tasks' => fn (Builder $q) => $q->open()])
            ->get()
            ->sortBy(fn (EventCommitteeMember $r) => [$r->is_coordinator ? 0 : 1, $r->member->full_name])
            ->values();

        $onCommittee = $rows->pluck('member_id')->all();

        return [
            ...$this->header->for($user, $event),
            'committee' => $rows->map(fn (EventCommitteeMember $r) => [
                'id' => $r->id,
                'member_id' => $r->member_id,
                'name' => $r->member->full_name,
                'membership_number' => $r->member->membership_number,
                'batch' => $r->member->batch_key,
                'phone' => $r->member->phone,
                'responsibility' => $r->responsibility,
                'is_coordinator' => $r->is_coordinator,
                'has_login' => $r->member->user_id !== null,
                'is_admin' => $r->member->user_id !== null && in_array($r->member->user_id, $adminIds, true),
                'open_tasks' => (int) $r->getAttribute('open_tasks'),
            ])->all(),
            'search' => $search ?? '',
            'candidates' => $this->candidates($search, $onCommittee),
        ];
    }

    /**
     * @param  list<string>  $exclude
     * @return list<array<string, mixed>>
     */
    private function candidates(?string $search, array $exclude): array
    {
        $search = trim((string) $search);
        if (mb_strlen($search) < 2) {
            return [];
        }

        $like = '%'.addcslashes($search, '%_\\').'%';
        $number = null;
        if (preg_match('/^\s*m?\s*-?\s*\d+\s*$/i', $search)) {
            try {
                $number = MembershipNumber::fromTyped($search)->value;
            } catch (MembershipException) {
            }
        }
        $digits = (string) preg_replace('/\D/', '', $search);

        return Member::query()->current()->whereNotIn('id', $exclude)
            ->where(function (Builder $q) use ($like, $number, $digits) {
                $q->where('full_name', 'like', $like)
                    ->when($number !== null, fn (Builder $q) => $q->orWhere('membership_number', $number))
                    ->when(strlen($digits) >= 6, fn (Builder $q) => $q->orWhere('phone', 'like', '%'.$digits.'%'));
            })
            ->orderBy('full_name')->limit(8)
            ->get(['id', 'full_name', 'membership_number', 'batch_key', 'user_id'])
            ->map(fn (Member $m) => [
                'id' => $m->id,
                'name' => $m->full_name,
                'membership_number' => $m->membership_number,
                'batch' => $m->batch_key,
                'has_login' => $m->user_id !== null,
            ])->values()->all();
    }
}
