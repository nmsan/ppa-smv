<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketSale;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A member's own tickets, for their membership page, grouped by event: coming
 * events soonest first, then past ones latest first. A sale is theirs when it
 * carries their membership (a member number at the desk, or bought while
 * signed in) or when its tickets went to the email on their record, which
 * received them anyway. Voided sales are left out.
 */
final readonly class ListMemberTicketsInteractor
{
    /** @return list<array<string, mixed>> */
    public function execute(string $memberId): array
    {
        $member = Member::query()->find($memberId);
        if ($member === null) {
            return [];
        }

        $email = $member->email === null ? null : strtolower(trim($member->email));
        $sales = TicketSale::query()->counting()
            ->where(fn (Builder $q) => $q->where('member_id', $member->id)
                ->when($email !== null, fn (Builder $q) => $q->orWhereRaw('LOWER(buyer_email) = ?', [$email])))
            ->pluck('id');

        $tickets = Ticket::query()->whereIn('sale_id', $sales)->with(['type', 'sale', 'event'])->orderBy('number')->get();
        $now = CarbonImmutable::now();

        /** @var Collection<int, Collection<int, Ticket>> $byEvent */
        $byEvent = $tickets->groupBy('event_id')->values();

        return $byEvent
            ->map(function (Collection $tickets) use ($now): array {
                /** @var Event $event */
                $event = $tickets->first()->event;

                return [
                    'id' => $event->id,
                    'name' => $event->name,
                    'venue' => $event->venue,
                    'starts_at' => $event->starts_at->format('Y-m-d H:i'),
                    'upcoming' => $event->starts_at->greaterThan($now->startOfDay()),
                    'tickets' => $tickets->map(fn (Ticket $t) => [
                        'number' => $t->label(),
                        'type' => $t->type->name,
                        'place' => $t->place,
                        'of' => $t->type->people,
                        'holder' => $t->holder_name ?? $t->sale->buyer_name,
                        'status' => match (true) {
                            $t->isCancelled() => 'cancelled',
                            $t->admitted_at !== null => 'admitted',
                            default => 'valid',
                        },
                        'url' => url('/t/'.$t->code),
                    ])->values()->all(),
                ];
            })
            ->sort(function (array $a, array $b): int {
                if ($a['upcoming'] !== $b['upcoming']) {
                    return $a['upcoming'] ? -1 : 1;
                }

                return $a['upcoming'] ? strcmp($a['starts_at'], $b['starts_at']) : strcmp($b['starts_at'], $a['starts_at']);
            })
            ->values()
            ->all();
    }
}
