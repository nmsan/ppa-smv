<?php

declare(strict_types=1);

namespace App\Events\Testing;

use App\Events\UseCases\Contracts\TicketRenderer;
use App\Events\UseCases\Responses\TicketCard;

/** Remembers which tickets were drawn instead of drawing them. */
final class FakeTicketRenderer implements TicketRenderer
{
    /** @var list<string> ticket numbers, in the order drawn */
    public array $drawn = [];

    public function qrSvg(string $text): string
    {
        return '<svg data-qr="'.e($text).'"></svg>';
    }

    public function png(TicketCard $card): string
    {
        $this->drawn[] = $card->number;

        return "PNG {$card->number}";
    }

    public function pdf(array $cards): string
    {
        foreach ($cards as $card) {
            $this->drawn[] = $card->number;
        }

        return 'PDF '.implode(',', array_map(fn (TicketCard $c) => $c->number, $cards));
    }
}
