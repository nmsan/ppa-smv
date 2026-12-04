<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\UseCases\Concerns\FindsGateEvent;
use App\Events\UseCases\Requests\GateSearchRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The scanner page: who is expected, who has come in, and, for a guest whose
 * phone has died, their tickets found by number, name or phone. Phones are
 * searched but never shown.
 */
final readonly class GetGateInteractor
{
    use FindsGateEvent;

    private const RECENT = 10;

    private const MATCHES = 20;

    public function __construct(private EventAccess $access) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId, GateSearchRequest $request): array
    {
        $event = $this->gateEvent($user, $eventId);
        $search = $request->q ?? '';
        $tickets = Ticket::query()->where('event_id', $event->id);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'venue' => $event->venue,
                'starts_at' => $event->starts_at->format('Y-m-d H:i'),
            ],
            'gate' => [
                'open' => $event->gateIsOpen(CarbonImmutable::now()),
                'opens_at' => $event->gateOpensAt()->format('Y-m-d H:i'),
                'closes_at' => $event->gateClosesAt()->format('Y-m-d H:i'),
            ],
            'counts' => [
                'expected' => (clone $tickets)->valid()->count(),
                'admitted' => (clone $tickets)->valid()->whereNotNull('admitted_at')->count(),
            ],
            'recent' => (clone $tickets)->whereNotNull('admitted_at')->with(['type', 'sale', 'admitter:id,name'])
                ->orderByDesc('admitted_at')->orderByDesc('number')->limit(self::RECENT)->get()
                ->map(fn (Ticket $t) => $this->row($t) + ['admitted_by' => $t->admitter?->name])->values()->all(),
            'search' => $search,
            'matches' => mb_strlen($search) < 2 ? [] : $this->matching(clone $tickets, $search)
                ->with(['type', 'sale'])->orderBy('number')->limit(self::MATCHES)->get()
                ->map(fn (Ticket $t) => $this->row($t))->values()->all(),
        ];
    }

    /**
     * "T-0042", "0042" or "42" is a ticket number; seven or more digits are a
     * phone number, matched on its last nine digits so 077… and +9477… agree;
     * anything else is part of a name.
     *
     * @param  Builder<Ticket>  $tickets
     * @return Builder<Ticket>
     */
    private function matching(Builder $tickets, string $search): Builder
    {
        $digits = (string) preg_replace('/\D+/', '', $search);

        if (preg_match('/^(?:T-?)?(\d{1,6})$/i', $search, $m) === 1) {
            return $tickets->where('number', (int) $m[1]);
        }
        if (strlen($digits) >= 7 && preg_match('/^[\d\s+()-]+$/', $search) === 1) {
            // Phones are kept as typed ("077 123-4567", "+94 77…"), so compare digits only.
            return $tickets->whereHas('sale', fn (Builder $q) => $q->whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(buyer_phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?",
                ['%'.substr($digits, -9)],
            ));
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        return $tickets->where(fn (Builder $q) => $q
            ->where('holder_name', 'like', $like)
            ->orWhereHas('sale', fn (Builder $s) => $s->where('buyer_name', 'like', $like)));
    }

    /** @return array<string, mixed> */
    private function row(Ticket $t): array
    {
        return [
            'id' => $t->id,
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
            'admitted_at' => $t->admitted_at?->format('Y-m-d H:i'),
        ];
    }
}
