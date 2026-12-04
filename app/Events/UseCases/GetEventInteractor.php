<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\Storage;

/** Everything on an event's page: its details, ticket types, figures, sales and admins. */
final readonly class GetEventInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);
        $types = $event->ticketTypes()->get();
        $tickets = Ticket::query()->where('event_id', $event->id)->orderBy('number')->get();
        $valid = $tickets->whereNull('cancelled_at');
        $sales = $event->sales()->with(['member:id,membership_number', 'seller:id,name'])->latest()->orderByDesc('id')->get();
        $typeNames = $types->pluck('name', 'id');
        $peopleOf = $types->pluck('people', 'id');

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'venue' => $event->venue,
                'starts_at' => $event->starts_at->format('Y-m-d H:i'),
                'description' => $event->description,
                'status' => $event->status->value,
                'sales_close_at' => $event->sales_close_at?->format('Y-m-d H:i'),
                'capacity' => $event->capacity,
                'artwork_url' => $this->artworkUrl($event->artwork_path),
            ],
            'ticket_types' => $types->map(function (TicketType $t) use ($valid): array {
                $people = $valid->where('ticket_type_id', $t->id);
                $units = intdiv($people->count(), $t->people);

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'price_cents' => $t->price_cents,
                    'people' => $t->people,
                    'quantity' => $t->quantity,
                    'members_only' => $t->members_only,
                    'on_sale' => $t->on_sale,
                    'colour' => $t->colour,
                    'artwork_url' => $this->artworkUrl($t->artwork_path),
                    'units_sold' => $units,
                    'units_left' => $t->quantity === null ? null : max(0, $t->quantity - $units),
                    'people_sold' => $people->count(),
                    'income_cents' => (int) $people->sum('price_cents'),
                ];
            })->values()->all(),
            'summary' => [
                'people_sold' => $valid->count(),
                'places_left' => $event->capacity === null ? null : max(0, $event->capacity - $valid->count()),
                'income_cents' => (int) $valid->sum('price_cents'),
                'sales' => $sales->whereNull('voided_at')->count(),
                'admitted' => $valid->whereNotNull('admitted_at')->count(),
            ],
            'sales' => $sales->map(fn (TicketSale $s) => [
                'id' => $s->id,
                'buyer_name' => $s->buyer_name,
                'buyer_phone' => $s->buyer_phone,
                'buyer_email' => $s->buyer_email,
                'member_number' => $s->member?->membership_number,
                'payment_method' => $s->payment_method->value,
                'reference' => $s->reference,
                'note' => $s->note,
                'total_cents' => $s->total_cents,
                'sold_at' => $s->created_at->format('Y-m-d H:i'),
                'sold_by' => $s->seller?->name,
                'tickets_sent_at' => $s->tickets_sent_at?->format('Y-m-d H:i'),
                'voided' => $s->isVoided(),
                'void_reason' => $s->void_reason,
                'tickets' => $tickets->where('sale_id', $s->id)->map(fn (Ticket $t) => [
                    'id' => $t->id,
                    'number' => $t->label(),
                    'type' => $typeNames[$t->ticket_type_id] ?? '',
                    'place' => $t->place,
                    'of' => (int) ($peopleOf[$t->ticket_type_id] ?? 1),
                    'cancelled' => $t->isCancelled(),
                    'admitted' => $t->admitted_at !== null,
                    'holder' => $t->holder_name ?? $s->buyer_name,
                    'url' => url('/t/'.$t->code),
                ])->values()->all(),
            ])->values()->all(),
            'admins' => $event->admins()->orderBy('name')->get(['users.id', 'users.name', 'users.email'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values()->all(),
            'public_url' => url('/events/'.$event->id.'/tickets'),
            'can' => [
                'appoint_admins' => $this->access->canCreateEvents($user),
                'void_sales' => $this->access->canVoidSales($user),
            ],
        ];
    }

    private function artworkUrl(?string $path): ?string
    {
        return $path === null ? null : Storage::disk('public')->url($path);
    }
}
