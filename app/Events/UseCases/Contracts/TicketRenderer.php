<?php

declare(strict_types=1);

namespace App\Events\UseCases\Contracts;

use App\Events\UseCases\Responses\TicketCard;

/** Draws tickets: the QR code for the page, a picture to share and a PDF to print. */
interface TicketRenderer
{
    /** An SVG QR code holding the text (the ticket's link). */
    public function qrSvg(string $text): string;

    /** The ticket as a PNG picture. */
    public function png(TicketCard $card): string;

    /**
     * The tickets as one PDF, one ticket per page.
     *
     * @param  list<TicketCard>  $cards
     */
    public function pdf(array $cards): string;
}
