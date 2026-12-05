<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\DeleteEventDocumentInteractor;
use App\Events\UseCases\DownloadEventDocumentInteractor;
use App\Events\UseCases\ListEventDocumentsInteractor;
use App\Events\UseCases\Requests\EventDocumentRequest;
use App\Events\UseCases\UploadEventDocumentInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** An event's Documents tab: posters, agreements, quotations, minutes. */
class EventDocumentController extends Controller
{
    public function index(Request $request, string $event, ListEventDocumentsInteractor $list): Response
    {
        return Inertia::render('admin/events/documents', $list->execute($request->user(), $event));
    }

    public function store(Request $request, string $event, UploadEventDocumentInteractor $upload): RedirectResponse
    {
        $document = $upload->execute($request->user(), $event, EventDocumentRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$document->title} added.");
    }

    public function download(Request $request, string $event, string $document, DownloadEventDocumentInteractor $download): HttpResponse
    {
        $file = $download->execute($request->user(), $event, $document);

        // Names can be in Sinhala or Tamil, so the header carries a plain fallback as well.
        return response($file->contents, 200, [
            'Content-Type' => $file->mimeType,
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $file->filename, Str::ascii($file->filename) ?: 'document'),
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function destroy(Request $request, string $event, string $document, DeleteEventDocumentInteractor $delete): RedirectResponse
    {
        $title = $delete->execute($request->user(), $event, $document);

        return back()->with('success', "{$title} removed.");
    }
}
