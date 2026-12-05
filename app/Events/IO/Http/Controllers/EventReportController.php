<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\ExportEventReportInteractor;
use App\Events\UseCases\ExportEventStatementPdfInteractor;
use App\Events\UseCases\GetEventReportInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Foundation\IO\Http\CsvDownload;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** An event's Reports tab and its downloads. */
class EventReportController extends Controller
{
    public function index(Request $request, string $event, GetEventReportInteractor $get): Response
    {
        return Inertia::render('admin/events/reports', $get->execute($request->user(), $event));
    }

    public function export(Request $request, string $event, string $report, ExportEventReportInteractor $export): StreamedResponse
    {
        $table = $export->execute($request->user(), $event, $report);

        return CsvDownload::of($table->filename, $table->headings, $table->rows);
    }

    public function statement(Request $request, string $event, ExportEventStatementPdfInteractor $export): FileResponse
    {
        $file = $export->execute($request->user(), $event);

        return response($file['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
        ]);
    }
}
