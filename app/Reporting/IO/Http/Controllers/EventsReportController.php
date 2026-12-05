<?php

declare(strict_types=1);

namespace App\Reporting\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Foundation\IO\Http\CsvDownload;
use App\Reporting\UseCases\GetEventsSummaryInteractor;
use App\Reporting\UseCases\Requests\EventsSummaryRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Events side by side, for the committee and the AGM. */
class EventsReportController extends Controller
{
    public function index(Request $request, GetEventsSummaryInteractor $summary): Response
    {
        return Inertia::render('admin/reports/events', $summary->execute($request->user(), EventsSummaryRequest::validateAndCreate($request->all())));
    }

    public function export(Request $request, GetEventsSummaryInteractor $summary): StreamedResponse
    {
        $data = $summary->execute($request->user(), EventsSummaryRequest::validateAndCreate($request->all()));
        $amount = fn (int $cents) => number_format($cents / 100, 2, '.', '');

        return CsvDownload::of("events-{$data['from']}-to-{$data['to']}.csv",
            ['Date', 'Event', 'Status', 'People', 'Came', 'Income', 'Expenses', 'Result', 'Still to come in'],
            array_map(fn (array $e) => [
                $e['starts_at'], $e['name'], $e['status_label'], (string) $e['people'], (string) $e['admitted'],
                $amount($e['income_cents']), $amount($e['expenses_cents']), $amount($e['result_cents']), $amount($e['outstanding_cents']),
            ], $data['events']));
    }
}
