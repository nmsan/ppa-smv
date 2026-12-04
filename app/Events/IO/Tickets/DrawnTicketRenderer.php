<?php

declare(strict_types=1);

namespace App\Events\IO\Tickets;

use App\Events\UseCases\Contracts\TicketRenderer;
use App\Events\UseCases\Responses\TicketCard;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Barryvdh\DomPDF\Facade\Pdf;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Draws tickets with GD: the artwork panel on the left, the stub on the right.
 * The QR code is always on plain white beside the artwork, never on top of it,
 * so any picture works and the code always scans. The PDF holds the same
 * picture, one ticket per page, so every format looks the same.
 */
final class DrawnTicketRenderer implements TicketRenderer
{
    private const WIDTH = 1500;

    private const HEIGHT = 600;

    private const ART_WIDTH = 1000;

    private const MAROON = '#4a0e17';

    private const GOLD = '#f0d27a';

    private const INK = '#1a1a1a';

    private const MUTED = '#5f5e5a';

    public function qrSvg(string $text): string
    {
        $matrix = $this->qrMatrix($text);
        $size = count($matrix);
        $path = '';
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= "M{$x} {$y}h1v1h-1z";
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 '.($size + 4).' '.($size + 4).'" shape-rendering="crispEdges">'
            .'<rect x="-2" y="-2" width="'.($size + 4).'" height="'.($size + 4).'" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
    }

    public function png(TicketCard $card): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($image, 0, 0, $this->colour($image, '#ffffff'));

        if (! $this->drawArtwork($image, $card->artworkPath)) {
            $this->drawPlainPanel($image, $card);
        }
        $this->drawStub($image, $card);

        ob_start();
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }

    public function pdf(array $cards): string
    {
        $pages = [];
        foreach ($cards as $card) {
            $pages[] = '<div class="page"><img src="data:image/png;base64,'.base64_encode($this->png($card)).'">'
                .'<p class="event">'.e($card->eventName).' &middot; '.e($card->startsAt->format('l j F Y, g.i a')).($card->venue ? ' &middot; '.e($card->venue) : '').'</p>'
                .'<p>Show this QR code at the entrance, on your phone or printed. Each person needs their own ticket. '
                .'Ticket '.e($card->number).' &middot; '.e($card->url).'</p></div>';
        }

        $html = '<html><head><meta charset="utf-8"><style>'
            .'@page { margin: 18mm; } body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #444; }'
            .'.page { page-break-after: always; } .page:last-child { page-break-after: auto; }'
            .'img { width: 100%; border: 0.4mm solid #ccc; } .event { font-weight: bold; color: #1a1a1a; margin-top: 6mm; }'
            .'</style></head><body>'.implode('', $pages).'</body></html>';

        return Pdf::loadHTML($html)->setPaper('a4', 'portrait')->output();
    }

    /** Scales the artwork to fill the panel, cropping what overflows. False when there is none, or it cannot be read. */
    private function drawArtwork(GdImage $image, ?string $path): bool
    {
        if ($path === null || ! Storage::disk('public')->exists($path)) {
            return false;
        }
        $art = @imagecreatefromstring((string) Storage::disk('public')->get($path));
        if ($art === false) {
            return false;
        }

        [$sw, $sh] = [imagesx($art), imagesy($art)];
        $scale = max(self::ART_WIDTH / $sw, self::HEIGHT / $sh);
        $cropW = (int) round(self::ART_WIDTH / $scale);
        $cropH = (int) round(self::HEIGHT / $scale);
        imagecopyresampled($image, $art, 0, 0, (int) (($sw - $cropW) / 2), (int) (($sh - $cropH) / 2), self::ART_WIDTH, self::HEIGHT, $cropW, $cropH);

        return true;
    }

    /** The design without artwork: school maroon and gold, with the crest. */
    private function drawPlainPanel(GdImage $image, TicketCard $card): void
    {
        imagefilledrectangle($image, 0, 0, self::ART_WIDTH - 1, self::HEIGHT, $this->colour($image, self::MAROON));
        $gold = $this->colour($image, self::GOLD);
        imagerectangle($image, 24, 24, self::ART_WIDTH - 25, self::HEIGHT - 25, $gold);

        $crest = public_path('images/brand/logo.png');
        if (is_file($crest) && ($logo = @imagecreatefromstring((string) file_get_contents($crest))) !== false) {
            $h = 110;
            $w = (int) round(imagesx($logo) * $h / imagesy($logo));
            imagecopyresampled($image, $logo, 60, 60, 0, 0, $w, $h, imagesx($logo), imagesy($logo));
        }

        $white = $this->colour($image, '#ffffff');
        $lines = $this->wrap($card->eventName, $this->font('serif-bold'), 46, self::ART_WIDTH - 120, 2);
        $y = 300 + (2 - count($lines)) * 30;
        foreach ($lines as $line) {
            $this->text($image, $line, 'serif-bold', 46, 60, $y, $white);
            $y += 62;
        }
        $this->text($image, $card->startsAt->format('l j F Y · g.i a'), 'sans', 24, 60, $y + 10, $gold, self::ART_WIDTH - 120);
        if ($card->venue !== null) {
            $this->text($image, $card->venue, 'sans', 24, 60, $y + 50, $gold, self::ART_WIDTH - 120);
        }
        $this->text($image, "Past Pupils' Association · Senanayake Central College, Madampe", 'sans', 16, 60, self::HEIGHT - 50,
            $this->colour($image, '#f5dfe4'), self::ART_WIDTH - 120);
    }

    private function drawStub(GdImage $image, TicketCard $card): void
    {
        $centre = self::ART_WIDTH + (self::WIDTH - self::ART_WIDTH) / 2;
        $grey = $this->colour($image, '#b4b2a9');
        for ($y = 0; $y < self::HEIGHT; $y += 16) {
            imagefilledrectangle($image, self::ART_WIDTH, $y, self::ART_WIDTH + 2, $y + 8, $grey);
        }

        $qrSize = 290;
        $qrLeft = (int) ($centre - $qrSize / 2);
        if ($card->status === 'cancelled') {
            imagefilledrectangle($image, $qrLeft, 28, $qrLeft + $qrSize, 28 + $qrSize, $this->colour($image, '#f1efe8'));
            $this->text($image, 'CANCELLED', 'sans-bold', 30, (int) $centre, 185, $this->colour($image, '#a32d2d'), null, true);
        } else {
            $this->drawQr($image, $card->url, $qrLeft, 28, $qrSize);
        }

        $label = mb_strtoupper($card->type).($card->of > 1 ? " · {$card->place} OF {$card->of}" : '');
        $box = imagettfbbox(17, 0, $this->font('sans-bold'), $label);
        $pillW = min(440, abs($box[2] - $box[0]) + 44);
        $pill = $this->colour($image, $card->colour);
        $this->roundedBox($image, (int) ($centre - $pillW / 2), 340, (int) ($centre + $pillW / 2), 382, 8, $pill);
        $this->text($image, $label, 'sans-bold', 17, (int) $centre, 369, $this->colour($image, $this->readableOn($card->colour)), 400, true);

        $ink = $this->colour($image, self::INK);
        $muted = $this->colour($image, self::MUTED);
        $this->text($image, $card->number, 'mono-bold', 30, (int) $centre, 432, $ink, null, true);
        $this->text($image, $card->holder, 'sans-bold', 21, (int) $centre, 472, $ink, 440, true);
        $this->text($image, $card->startsAt->format('D j M Y · g.i a'), 'sans', 17, (int) $centre, 507, $muted, 440, true);
        $this->text($image, $card->memberNumber !== null ? "Member {$card->memberNumber}" : ($card->venue ?? ''), 'sans', 16, (int) $centre, 537, $muted, 440, true);
        $this->text($image, $card->eventName, 'sans', 14, (int) $centre, 572, $muted, 440, true);
    }

    private function drawQr(GdImage $image, string $text, int $left, int $top, int $size): void
    {
        $matrix = $this->qrMatrix($text);
        $modules = count($matrix) + 4;                       // two modules of quiet zone on each side
        $cell = intdiv($size, $modules);
        $offset = (int) (($size - $cell * $modules) / 2) + 2 * $cell;
        $black = $this->colour($image, '#000000');
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $x0 = $left + $offset + $x * $cell;
                    $y0 = $top + $offset + $y * $cell;
                    imagefilledrectangle($image, $x0, $y0, $x0 + $cell - 1, $y0 + $cell - 1, $black);
                }
            }
        }
    }

    /** @return list<list<bool>> */
    private function qrMatrix(string $text): array
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $rows = [];
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = [];
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row[] = $matrix->get($x, $y) === 1;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** Writes one line; too long, it is shortened with an ellipsis. $y is the baseline. */
    private function text(GdImage $image, string $text, string $font, int $size, int $x, int $y, int $colour, ?int $maxWidth = null, bool $centred = false): void
    {
        $path = $this->font($font);
        if ($maxWidth !== null) {
            $text = $this->fit($text, $path, $size, $maxWidth);
        }
        if ($centred) {
            $box = imagettfbbox($size, 0, $path, $text);
            $x -= (int) (abs($box[2] - $box[0]) / 2);
        }
        imagettftext($image, $size, 0, $x, $y, $colour, $path, $text);
    }

    private function fit(string $text, string $font, int $size, int $maxWidth): string
    {
        $width = fn (string $t) => abs(imagettfbbox($size, 0, $font, $t)[2]);
        if ($width($text) <= $maxWidth) {
            return $text;
        }
        while (mb_strlen($text) > 1 && $width($text.'…') > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).'…';
    }

    /** @return list<string> at most $max lines; the last is shortened if it does not fit */
    private function wrap(string $text, string $font, int $size, int $maxWidth, int $max): array
    {
        $lines = [''];
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $last = count($lines) - 1;
            $try = trim($lines[$last].' '.$word);
            if ($lines[$last] === '' || abs(imagettfbbox($size, 0, $font, $try)[2]) <= $maxWidth) {
                $lines[$last] = $try;
            } else {
                $lines[] = $word;
            }
        }
        if (count($lines) > $max) {
            $lines = array_slice($lines, 0, $max - 1) + [$max - 1 => implode(' ', array_slice($lines, $max - 1))];
        }

        return array_map(fn (string $l) => $this->fit($l, $font, $size, $maxWidth), $lines);
    }

    private function roundedBox(GdImage $image, int $x1, int $y1, int $x2, int $y2, int $r, int $colour): void
    {
        imagefilledrectangle($image, $x1 + $r, $y1, $x2 - $r, $y2, $colour);
        imagefilledrectangle($image, $x1, $y1 + $r, $x2, $y2 - $r, $colour);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($image, $cx, $cy, $r * 2, $r * 2, $colour);
        }
    }

    private function colour(GdImage $image, string $hex): int
    {
        [$r, $g, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');

        return (int) imagecolorallocate($image, (int) $r, (int) $g, (int) $b);
    }

    /** Dark text on a light pill, white on a dark one. */
    private function readableOn(string $hex): string
    {
        [$r, $g, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.6 ? self::INK : '#ffffff';
    }

    /** The DejaVu fonts that come with dompdf, so the picture and the PDF share one typeface. */
    private function font(string $name): string
    {
        $file = match ($name) {
            'sans-bold' => 'DejaVuSans-Bold.ttf',
            'serif-bold' => 'DejaVuSerif-Bold.ttf',
            'mono-bold' => 'DejaVuSansMono-Bold.ttf',
            default => 'DejaVuSans.ttf',
        };

        return base_path('vendor/dompdf/dompdf/lib/fonts/'.$file);
    }
}
