<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Contracts\TicketRenderer;
use App\Events\UseCases\Responses\TicketFile;

/** One ticket as a picture (to share on WhatsApp) or a PDF (to print). */
final readonly class DownloadTicketInteractor
{
    public function __construct(private ShowTicketInteractor $show, private TicketRenderer $renderer) {}

    public function execute(string $code, string $format): TicketFile
    {
        $card = $this->show->execute($code);

        return $format === 'pdf'
            ? new TicketFile($card->number.'.pdf', 'application/pdf', $this->renderer->pdf([$card]))
            : new TicketFile($card->number.'.png', 'image/png', $this->renderer->png($card));
    }
}
