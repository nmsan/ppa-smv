<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventNotice;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\OrderStatus;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The Overview tab of an event's workspace: a few figures, the things that
 * need someone now, the notices sent, and the event's admins. "Needs you"
 * lists only what the viewer can act on (docs/design/events-ux.md).
 */
final readonly class GetEventOverviewInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);
        $valid = Ticket::query()->where('event_id', $event->id)->valid()->get(['id', 'price_cents', 'admitted_at']);
        $header = $this->header->for($user, $event);

        return [
            ...$header,
            'summary' => [
                'people_sold' => $valid->count(),
                'capacity' => $event->capacity,
                'places_left' => $event->capacity === null ? null : max(0, $event->capacity - $valid->count()),
                'income_cents' => (int) $valid->sum('price_cents'),
                'sales' => $event->sales()->whereNull('voided_at')->count(),
                'admitted' => $valid->whereNotNull('admitted_at')->count(),
                'ticket_types' => $event->ticketTypes()->count(),
                'tasks_done' => $event->tasks()->where('status', 'done')->count(),
                'tasks_total' => $event->tasks()->count(),
            ],
            'needs' => $this->needs($user, $event, $header['can']),
            'notices' => $this->notices($event),
            'admins' => $event->admins()->orderBy('name')->get(['users.id', 'users.name', 'users.email'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values()->all(),
            'public_url' => url('/events/'.$event->id.'/tickets'),
            'gate_url' => url('/events/'.$event->id.'/gate'),
        ];
    }

    /**
     * @param  array<string, bool>  $can
     * @return list<array{key: string, title: string, detail: string, tab: ?string}>
     */
    private function needs(User $user, Event $event, array $can): array
    {
        $needs = [];

        if ($event->status === EventStatus::Draft) {
            if ($event->venue === null) {
                $needs[] = ['key' => 'venue', 'title' => 'Add the venue', 'detail' => 'Sales cannot open until the event has a venue.', 'tab' => null];
            }
            if (! $event->ticketTypes()->where('on_sale', true)->exists()) {
                $needs[] = ['key' => 'ticket_types', 'title' => 'Add ticket types', 'detail' => 'Say what people can buy: Member, Couple, a table.', 'tab' => 'tickets'];
            }
            if ($needs === [] && $event->starts_at > CarbonImmutable::now()) {
                $needs[] = ['key' => 'open', 'title' => 'Ready to open sales', 'detail' => 'Everything is in place. Open sales when you are ready.', 'tab' => null];
            }
        }

        if ($event->status === EventStatus::Cancelled) {
            $toRefund = $event->sales()->whereNull('voided_at')->count();
            if ($toRefund > 0) {
                $needs[] = ['key' => 'refund_sales', 'title' => $toRefund.' '.($toRefund === 1 ? 'sale' : 'sales').' to refund',
                    'detail' => 'Refund each buyer, then void the sale with the refund reference as the reason.', 'tab' => 'tickets'];
            }
        }

        if ($this->access->canRefund($user)) {
            $late = TicketOrder::query()->where('event_id', $event->id)->where('status', OrderStatus::NeedsRefund->value)->count();
            if ($late > 0) {
                $needs[] = ['key' => 'late_payments', 'title' => $late.' online '.($late === 1 ? 'payment' : 'payments').' to refund',
                    'detail' => 'Paid after the places had gone.', 'tab' => 'refunds'];
            }
        }

        $failed = EventNotice::query()->where('event_id', $event->id)->whereIn('kind', EventNotice::EVENT_WIDE)->whereNull('sent_at')->count();
        if ($failed > 0) {
            $needs[] = ['key' => 'notices', 'title' => $failed.' '.($failed === 1 ? 'person was' : 'people were').' not reached',
                'detail' => 'Their email failed or they have none. Call them: the numbers are on the Notices tab.', 'tab' => 'notices'];
        }

        $overdue = $event->tasks()->open()->whereDate('due_on', '<', CarbonImmutable::today()->toDateString())->count();
        if ($overdue > 0) {
            $needs[] = ['key' => 'overdue_tasks', 'title' => $overdue.' overdue '.($overdue === 1 ? 'task' : 'tasks'),
                'detail' => 'Past their date and not done. Check in with the people doing them.', 'tab' => 'tasks'];
        }

        if ($can['verify_expenses']) {
            $toVerify = $event->expenses()->counting()->whereNull('verified_at')->count();
            if ($toVerify > 0) {
                $needs[] = ['key' => 'verify_expenses', 'title' => $toVerify.' '.($toVerify === 1 ? 'expense' : 'expenses').' to verify',
                    'detail' => 'Check each against its receipt.', 'tab' => 'money'];
            }
        }

        if ($can['mark_held']) {
            $needs[] = ['key' => 'held', 'title' => 'Mark the event as held', 'detail' => 'It has started. Marking it held keeps its records as they are.', 'tab' => null];
        }

        return $needs;
    }

    /** One row per notice sent (a cancellation, a move), newest first, with who could not be reached. */
    private function notices(Event $event): array
    {
        /** @var Collection<int, EventNotice> $rows */
        $rows = EventNotice::query()->where('event_id', $event->id)->whereIn('kind', EventNotice::EVENT_WIDE)->orderByDesc('created_at')->orderBy('recipient_name')->get();

        return $rows->groupBy(fn (EventNotice $n) => $n->kind.'|'.$n->batch)->map(function (Collection $group): array {
            /** @var EventNotice $first */
            $first = $group->first();

            return [
                'kind' => $first->kind,
                'title' => $first->kind === EventNotice::CANCELLED ? 'Cancellation notice' : 'Change of date or venue',
                'at' => $first->created_at->format('Y-m-d H:i'),
                'sent' => $group->whereNotNull('sent_at')->count(),
                'failed' => $group->whereNull('sent_at')->map(fn (EventNotice $n) => [
                    'name' => $n->recipient_name,
                    'email' => $n->recipient_email,
                    'phone' => $n->recipient_phone,
                    'reason' => $n->failed_reason,
                ])->values()->all(),
            ];
        })->values()->all();
    }
}
