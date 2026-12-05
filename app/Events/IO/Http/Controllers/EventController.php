<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AddTicketTypeInteractor;
use App\Events\UseCases\AppointEventAdminsInteractor;
use App\Events\UseCases\CancelEventInteractor;
use App\Events\UseCases\CloseTicketSalesInteractor;
use App\Events\UseCases\CreateEventInteractor;
use App\Events\UseCases\DownloadSaleTicketsInteractor;
use App\Events\UseCases\DuplicateEventInteractor;
use App\Events\UseCases\GetEventInteractor;
use App\Events\UseCases\GetEventOverviewInteractor;
use App\Events\UseCases\ListEventsInteractor;
use App\Events\UseCases\ListRefundsInteractor;
use App\Events\UseCases\MarkEventHeldInteractor;
use App\Events\UseCases\NameSaleGuestsInteractor;
use App\Events\UseCases\OpenTicketSalesInteractor;
use App\Events\UseCases\RecordRefundInteractor;
use App\Events\UseCases\RecordTicketSaleInteractor;
use App\Events\UseCases\Requests\AppointEventAdminsRequest;
use App\Events\UseCases\Requests\CancelEventRequest;
use App\Events\UseCases\Requests\EventDetailsRequest;
use App\Events\UseCases\Requests\NameGuestsRequest;
use App\Events\UseCases\Requests\RecordRefundRequest;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\Events\UseCases\Requests\SendSaleTicketsRequest;
use App\Events\UseCases\Requests\TicketArtworkRequest;
use App\Events\UseCases\Requests\TicketTypeRequest;
use App\Events\UseCases\Requests\VoidTicketSaleRequest;
use App\Events\UseCases\SendSaleTicketsInteractor;
use App\Events\UseCases\UpdateEventInteractor;
use App\Events\UseCases\UpdateTicketTypeInteractor;
use App\Events\UseCases\UploadTicketArtworkInteractor;
use App\Events\UseCases\VoidTicketSaleInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Events and their tickets, for the treasurer, super admins and each event's admins. Each action calls one interactor. */
class EventController extends Controller
{
    public function index(Request $request, ListEventsInteractor $list): Response
    {
        return Inertia::render('admin/events/index', $list->execute($request->user()));
    }

    /** The workspace's Overview tab: how the event is doing and what needs doing. */
    public function show(Request $request, string $event, GetEventOverviewInteractor $get): Response
    {
        return Inertia::render('admin/events/overview', $get->execute($request->user(), $event));
    }

    public function tickets(Request $request, string $event, GetEventInteractor $get): Response
    {
        return Inertia::render('admin/events/tickets', $get->execute($request->user(), $event));
    }

    public function store(Request $request, CreateEventInteractor $create): RedirectResponse
    {
        $event = $create->execute($request->user(), EventDetailsRequest::validateAndCreate($request->all()));

        return to_route('admin.events.show', $event->id)->with('success', "{$event->name} created. Add its ticket types next.");
    }

    public function update(Request $request, string $event, UpdateEventInteractor $update): RedirectResponse
    {
        $update->execute($request->user(), $event, EventDetailsRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Event details saved.');
    }

    public function open(Request $request, string $event, OpenTicketSalesInteractor $open): RedirectResponse
    {
        $open->execute($request->user(), $event);

        return back()->with('success', 'Tickets are on sale.');
    }

    public function close(Request $request, string $event, CloseTicketSalesInteractor $close): RedirectResponse
    {
        $close->execute($request->user(), $event);

        return back()->with('success', 'Ticket sales closed.');
    }

    public function cancel(Request $request, string $event, CancelEventInteractor $cancel): RedirectResponse
    {
        $cancel->execute($request->user(), $event, CancelEventRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Event cancelled. Ticket holders and the event admins have been told.');
    }

    public function held(Request $request, string $event, MarkEventHeldInteractor $mark): RedirectResponse
    {
        $mark->execute($request->user(), $event);

        return back()->with('success', 'Marked as held.');
    }

    public function duplicate(Request $request, string $event, DuplicateEventInteractor $duplicate): RedirectResponse
    {
        $copy = $duplicate->execute($request->user(), $event);

        return to_route('admin.events.show', $copy->id)->with('success', 'Copy made as a draft. Set its date before opening sales.');
    }

    public function admins(Request $request, string $event, AppointEventAdminsInteractor $appoint): RedirectResponse
    {
        $appoint->execute($request->user(), $event, AppointEventAdminsRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Event admins saved.');
    }

    public function addType(Request $request, string $event, AddTicketTypeInteractor $add): RedirectResponse
    {
        $type = $add->execute($request->user(), $event, TicketTypeRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$type->name} tickets added.");
    }

    public function updateType(Request $request, string $event, string $type, UpdateTicketTypeInteractor $update): RedirectResponse
    {
        $saved = $update->execute($request->user(), $event, $type, TicketTypeRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$saved->name} tickets saved.");
    }

    public function sell(Request $request, string $event, RecordTicketSaleInteractor $record): RedirectResponse
    {
        $sale = $record->execute($request->user(), $event, RecordTicketSaleRequest::validateAndCreate($request->all()));
        $count = $sale->tickets()->count();

        return back()->with('success', $count.' '.($count === 1 ? 'ticket' : 'tickets')." issued to {$sale->buyer_name}.");
    }

    public function void(Request $request, string $sale, VoidTicketSaleInteractor $void): RedirectResponse
    {
        $void->execute($request->user(), $sale, VoidTicketSaleRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Sale voided. Its tickets are cancelled.');
    }

    public function sendTickets(Request $request, string $sale, SendSaleTicketsInteractor $send): RedirectResponse
    {
        $to = $send->execute($request->user(), $sale, SendSaleTicketsRequest::validateAndCreate($request->all()));

        return back()->with('success', "Tickets emailed to {$to}.");
    }

    public function nameGuests(Request $request, string $sale, NameSaleGuestsInteractor $name): RedirectResponse
    {
        $name->execute($request->user(), $sale, NameGuestsRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Guest names saved.');
    }

    public function refunds(Request $request, ListRefundsInteractor $list): Response
    {
        return Inertia::render('admin/events/refunds', $list->execute($request->user()));
    }

    public function refunded(Request $request, string $order, RecordRefundInteractor $record): RedirectResponse
    {
        $refunded = $record->execute($request->user(), $order, RecordRefundRequest::validateAndCreate($request->all()));

        return back()->with('success', "Refund to {$refunded->buyer_name} recorded.");
    }

    public function artwork(Request $request, string $event, UploadTicketArtworkInteractor $upload): RedirectResponse
    {
        $path = $upload->execute($request->user(), $event, TicketArtworkRequest::validateAndCreate($request->all()));

        return back()->with('success', $path === null ? 'Ticket artwork removed. Tickets use the plain design.' : 'Ticket artwork saved.');
    }

    public function saleTickets(Request $request, string $sale, DownloadSaleTicketsInteractor $download): HttpResponse
    {
        return TicketController::file($download->execute($request->user(), $sale));
    }
}
