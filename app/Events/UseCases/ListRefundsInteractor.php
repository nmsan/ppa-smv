<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\GetBooksChoicesInteractor;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\OrderStatus;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;

/**
 * Online payments that arrived after their places had gone, oldest first so
 * the longest wait is refunded first, and the latest refunds made. The
 * buyer's phone and email are shown: the treasurer contacts them.
 */
final readonly class ListRefundsInteractor
{
    private const RECENT = 20;

    public function __construct(private EventAccess $access, private GetBooksChoicesInteractor $books) {}

    /** @return array{due: list<array<string, mixed>>, refunded: list<array<string, mixed>>} */
    public function execute(User $user): array
    {
        if (! $this->access->canRefund($user)) {
            throw EventsException::onlyTreasurerRefunds();
        }

        $base = fn () => TicketOrder::query()->with(['event:id,name', 'refunder:id,name']);

        return [
            'books' => $this->books->execute($user),
            'due' => $base()->where('status', OrderStatus::NeedsRefund->value)->orderBy('paid_at')->orderBy('id')->get()
                ->map($this->row(...))->values()->all(),
            'refunded' => $base()->where('status', OrderStatus::Refunded->value)->orderByDesc('refunded_at')->limit(self::RECENT)->get()
                ->map($this->row(...))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function row(TicketOrder $o): array
    {
        return [
            'id' => $o->id,
            'event' => $o->event->name,
            'buyer_name' => $o->buyer_name,
            'buyer_phone' => $o->buyer_phone,
            'buyer_email' => $o->buyer_email,
            'total_cents' => $o->total_cents,
            'payment_reference' => $o->payment_reference,
            'paid_at' => $o->paid_at?->format('Y-m-d H:i'),
            'refunded_at' => $o->refunded_at?->format('Y-m-d H:i'),
            'refunded_by' => $o->refunder?->name,
            'refund_reference' => $o->refund_reference,
            'refund_note' => $o->refund_note,
        ];
    }
}
