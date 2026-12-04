<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\Contracts\TicketRenderer;
use App\Events\UseCases\Responses\TicketEmail;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emails a sale's tickets and notes when. Called after the sale is saved: an
 * email that fails must never undo a sale someone has paid for, so a failure
 * is logged (by sale, never by address) and the sale is left marked unsent.
 */
final readonly class TicketEmails
{
    public function __construct(private TicketCards $cards, private TicketRenderer $renderer, private TicketMailer $mailer) {}

    /** @return bool whether the email went */
    public function send(TicketSale $sale, string $to, ?string $orderUrl = null): bool
    {
        $sale->loadMissing('event');
        $cards = $sale->tickets()->orderBy('number')->get()->map(fn ($t) => $this->cards->for($t))->values()->all();

        try {
            $this->mailer->send(new TicketEmail(
                to: $to,
                buyerName: $sale->buyer_name,
                eventName: $sale->event->name,
                startsAt: $sale->event->starts_at,
                venue: $sale->event->venue,
                tickets: $cards,
                pdf: $this->renderer->pdf($cards),
                pdfName: self::pdfName($sale),
                orderUrl: $orderUrl,
            ));
        } catch (Throwable $e) {
            Log::warning('Tickets could not be emailed.', ['sale' => $sale->id, 'error' => $e->getMessage()]);

            return false;
        }

        $sale->markTicketsSent();
        $sale->save();

        return true;
    }

    /** "Dinner dance 2027 - Ruwan Dias.pdf", without characters a file name cannot hold. */
    public static function pdfName(TicketSale $sale): string
    {
        return trim((string) preg_replace('/[^\pL\pN ,.()-]+/u', '', "{$sale->event->name} - {$sale->buyer_name}")).'.pdf';
    }
}
