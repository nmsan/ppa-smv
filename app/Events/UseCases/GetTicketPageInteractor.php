<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Contracts\TicketRenderer;

/** The public ticket page: the ticket and its QR code. */
final readonly class GetTicketPageInteractor
{
    public function __construct(private ShowTicketInteractor $show, private TicketRenderer $renderer) {}

    /** @return array{ticket: array<string, mixed>, qr_svg: ?string} */
    public function execute(string $code): array
    {
        $card = $this->show->execute($code);

        return [
            'ticket' => $card->toArray(),
            // A cancelled ticket shows no QR code, so a screenshot of it is no use at the gate.
            'qr_svg' => $card->status === 'cancelled' ? null : $this->renderer->qrSvg($card->url),
        ];
    }
}
