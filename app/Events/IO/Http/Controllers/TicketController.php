<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\DownloadTicketInteractor;
use App\Events\UseCases\GetTicketPageInteractor;
use App\Events\UseCases\Responses\TicketFile;
use App\Foundation\IO\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The public ticket page behind each QR code, and its picture and PDF. No sign-in: the code is the key. */
class TicketController extends Controller
{
    public function show(string $code, GetTicketPageInteractor $page): Response
    {
        return Inertia::render('public/ticket', $page->execute($code));
    }

    public function png(string $code, DownloadTicketInteractor $download): HttpResponse
    {
        return self::file($download->execute($code, 'png'));
    }

    public function pdf(string $code, DownloadTicketInteractor $download): HttpResponse
    {
        return self::file($download->execute($code, 'pdf'));
    }

    public static function file(TicketFile $file): HttpResponse
    {
        return response($file->contents, 200, [
            'Content-Type' => $file->mimeType,
            'Content-Disposition' => 'inline; filename="'.addcslashes($file->filename, '"\\').'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
