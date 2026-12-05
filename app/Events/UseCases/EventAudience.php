<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventNotice;
use App\Membership\Entities\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Members who can be told about an event: in good standing, with an email,
 * and not told about it already. Used for the count shown before sending
 * and for the sending itself, so the two always agree.
 */
final readonly class EventAudience
{
    /** @return Builder<Member> */
    public function members(Event $event, ?int $batchKey = null): Builder
    {
        $told = EventNotice::query()->where('event_id', $event->id)->where('kind', EventNotice::ANNOUNCED)
            ->whereNotNull('recipient_email')->select('recipient_email');

        return Member::query()->current()
            ->whereNotNull('email')->where('email', '!=', '')
            ->when($batchKey !== null, fn (Builder $q) => $q->where('batch_key', $batchKey))
            ->whereNotIn(DB::raw('lower(email)'), $told);
    }

    /** @return list<array{name: string, email: string, phone: ?string}> */
    public function recipients(Event $event, ?int $batchKey = null): array
    {
        $seen = [];
        $people = [];
        foreach ($this->members($event, $batchKey)->orderBy('full_name')->get(['full_name', 'email', 'phone']) as $member) {
            /** @var Member $member */
            $email = mb_strtolower(trim((string) $member->email));
            if (isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;
            $people[] = ['name' => $member->full_name, 'email' => $email, 'phone' => $member->phone];
        }

        return $people;
    }

    /**
     * How many each audience would reach now.
     *
     * @return array{all: int, batches: list<array{key: int, members: int}>}
     */
    public function counts(Event $event): array
    {
        $byBatch = $this->members($event)->whereNotNull('batch_key')
            ->groupBy('batch_key')->orderByDesc('batch_key')
            ->pluck(DB::raw('count(distinct lower(email)) as total'), 'batch_key');

        return [
            'all' => (int) $this->members($event)->distinct()->count(DB::raw('lower(email)')),
            'batches' => $byBatch->map(fn ($n, $key) => ['key' => (int) $key, 'members' => (int) $n])->values()->all(),
        ];
    }

    public function batchCanBeReached(int $batchKey): bool
    {
        return Member::query()->current()->where('batch_key', $batchKey)->whereNotNull('email')->where('email', '!=', '')->exists();
    }
}
