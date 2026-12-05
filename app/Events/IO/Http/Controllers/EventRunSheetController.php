<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AddScheduleItemInteractor;
use App\Events\UseCases\DeleteScheduleItemInteractor;
use App\Events\UseCases\DownloadRunSheetPdfInteractor;
use App\Events\UseCases\GetRunSheetInteractor;
use App\Events\UseCases\Requests\ScheduleItemRequest;
use App\Events\UseCases\UpdateScheduleItemInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** An event's Run sheet tab: the timetable for the day. */
class EventRunSheetController extends Controller
{
    public function index(Request $request, string $event, GetRunSheetInteractor $get): Response
    {
        return Inertia::render('admin/events/run-sheet', $get->execute($request->user(), $event));
    }

    public function store(Request $request, string $event, AddScheduleItemInteractor $add): RedirectResponse
    {
        $item = $add->execute($request->user(), $event, ScheduleItemRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$item->starts_at} {$item->title} added.");
    }

    public function update(Request $request, string $event, string $item, UpdateScheduleItemInteractor $update): RedirectResponse
    {
        $update->execute($request->user(), $event, $item, ScheduleItemRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, string $event, string $item, DeleteScheduleItemInteractor $delete): RedirectResponse
    {
        $delete->execute($request->user(), $event, $item);

        return back()->with('success', 'Taken off the run sheet.');
    }

    public function pdf(Request $request, string $event, DownloadRunSheetPdfInteractor $download): HttpResponse
    {
        return TicketController::file($download->execute($request->user(), $event));
    }
}
