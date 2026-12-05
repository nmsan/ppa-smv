<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventTask;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\OrderStatus;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One event's figures for the committee: tickets, who came, payments, the
 * statement, sponsorship and tasks. Read straight from the records, nothing
 * stored; names only, no contact details.
 */
final readonly class GetEventReportInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header, private EventStatement $statement) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);

        return [
            ...$this->header->for($user, $event),
            'tickets' => $this->tickets($event),
            'participation' => $this->participation($event),
            'payments' => $this->payments($event),
            'statement' => $this->statement->for($event),
            'support' => $this->statement->support($event),
            'tasks' => $this->tasks($event),
        ];
    }

    /** @return array<string, mixed> */
    private function tickets(Event $event): array
    {
        /** @var Collection<int, Ticket> $tickets */
        $tickets = Ticket::query()->where('event_id', $event->id)->get();
        $valid = $tickets->whereNull('cancelled_at');

        $types = $event->ticketTypes()->orderBy('position')->get()->map(function ($type) use ($tickets, $valid) {
            $sold = $valid->where('ticket_type_id', $type->id);

            return [
                'name' => $type->name,
                'price_cents' => $type->price_cents,
                'people' => $sold->count(),
                'revenue_cents' => (int) $sold->sum('price_cents'),
                'cancelled' => $tickets->where('ticket_type_id', $type->id)->whereNotNull('cancelled_at')->count(),
                'left' => $type->quantity === null ? null : max(0, $type->quantity - $sold->count()),
            ];
        })->values()->all();

        $sales = TicketSale::query()->where('event_id', $event->id)->counting()->get(['id', 'payment_method', 'total_cents', 'created_at']);
        $methods = $sales->groupBy(fn (TicketSale $s) => $s->payment_method->value)->map(fn (Collection $group) => [
            'method' => $group->first()->payment_method->label(),
            'sales' => $group->count(),
            'revenue_cents' => (int) $group->sum('total_cents'),
        ])->sortByDesc('revenue_cents')->values()->all();

        $days = $sales->groupBy(fn (TicketSale $s) => $s->created_at->toDateString())->map(fn (Collection $group, string $day) => [
            'day' => $day,
            'sales' => $group->count(),
            'people' => $valid->whereIn('sale_id', $group->pluck('id'))->count(),
            'revenue_cents' => (int) $group->sum('total_cents'),
        ])->sortKeys()->values()->all();

        return [
            'people' => $valid->count(),
            'revenue_cents' => (int) $valid->sum('price_cents'),
            'sales' => $sales->count(),
            'capacity' => $event->capacity,
            'types' => $types,
            'methods' => $methods,
            'days' => $days,
        ];
    }

    /** @return array<string, mixed> */
    private function participation(Event $event): array
    {
        $valid = Ticket::query()->where('event_id', $event->id)->valid()->get(['id', 'admitted_at']);
        $admitted = $valid->whereNotNull('admitted_at');
        // Until the doors have opened nobody is a no-show yet.
        $started = $event->status === EventStatus::Held || CarbonImmutable::now() >= $event->starts_at;

        return [
            'people' => $valid->count(),
            'admitted' => $admitted->count(),
            'no_shows' => $started ? $valid->count() - $admitted->count() : null,
            'by_hour' => $admitted->groupBy(fn (Ticket $t) => $t->admitted_at->format('H:00'))
                ->map(fn (Collection $g, string $hour) => ['hour' => $hour, 'admitted' => $g->count()])->sortKeys()->values()->all(),
        ];
    }

    /** @return array<string, array{count: int, cents: int}> */
    private function payments(Event $event): array
    {
        $orders = fn (string $status) => TicketOrder::query()->where('event_id', $event->id)->where('status', $status);
        $pending = TicketOrder::query()->where('event_id', $event->id)->holding();
        $voided = TicketSale::query()->where('event_id', $event->id)->whereNotNull('voided_at');
        $received = TicketSale::query()->where('event_id', $event->id)->counting();

        return [
            'received' => ['count' => $received->count(), 'cents' => (int) $received->sum('total_cents')],
            'pending_online' => ['count' => $pending->count(), 'cents' => (int) (clone $pending)->sum('total_cents')],
            'refunds_due' => ['count' => $orders(OrderStatus::NeedsRefund->value)->count(), 'cents' => (int) $orders(OrderStatus::NeedsRefund->value)->sum('total_cents')],
            'refunds_done' => ['count' => $orders(OrderStatus::Refunded->value)->count(), 'cents' => (int) $orders(OrderStatus::Refunded->value)->sum('total_cents')],
            'voided_sales' => ['count' => $voided->count(), 'cents' => (int) (clone $voided)->sum('total_cents')],
        ];
    }

    /** @return array<string, mixed> */
    private function tasks(Event $event): array
    {
        $today = CarbonImmutable::today();
        /** @var Collection<int, EventTask> $tasks */
        $tasks = $event->tasks()->get();
        $overdue = fn (Collection $c) => $c->filter(fn (EventTask $t) => $t->isOverdue($today))->count();

        $people = EventCommitteeMember::query()->where('event_id', $event->id)->with('member:id,full_name')->get()
            ->map(function (EventCommitteeMember $place) use ($tasks, $overdue) {
                $theirs = $tasks->where('assignee_id', $place->id);

                return [
                    'name' => $place->member->full_name,
                    'responsibility' => $place->responsibility,
                    'total' => $theirs->count(),
                    'done' => $theirs->filter(fn (EventTask $t) => $t->isDone())->count(),
                    'overdue' => $overdue($theirs),
                ];
            })->filter(fn (array $row) => $row['total'] > 0)->sortBy('name')->values()->all();

        $unassigned = $tasks->whereNull('assignee_id');

        return [
            'total' => $tasks->count(),
            'done' => $tasks->filter(fn (EventTask $t) => $t->isDone())->count(),
            'overdue' => $overdue($tasks),
            'by_person' => $people,
            'unassigned' => $unassigned->count(),
        ];
    }
}
