<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\ConfirmTicketPaymentInteractor;
use App\Events\UseCases\DownloadOrderTicketsInteractor;
use App\Events\UseCases\GetTicketOrderInteractor;
use App\Events\UseCases\GetTicketShopInteractor;
use App\Events\UseCases\ListTicketedEventsInteractor;
use App\Events\UseCases\NameOrderGuestsInteractor;
use App\Events\UseCases\Requests\NameGuestsRequest;
use App\Events\UseCases\Requests\StartTicketOrderRequest;
use App\Events\UseCases\StartTicketOrderInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Buying tickets online, for anyone: choose, pay at the gateway, come back to the order. */
class TicketShopController extends Controller
{
    public function index(ListTicketedEventsInteractor $list): Response
    {
        return Inertia::render('public/events', ['events' => $list->execute()]);
    }

    public function show(Request $request, string $event, GetTicketShopInteractor $shop): Response
    {
        return Inertia::render('public/buy-tickets', $shop->execute($request->user(), $event));
    }

    public function order(Request $request, string $event, StartTicketOrderInteractor $start): HttpResponse
    {
        $redirect = $start->execute($request->user(), $event, StartTicketOrderRequest::validateAndCreate($request->all()));

        return Inertia::location($redirect->url);
    }

    public function orderPage(string $code, GetTicketOrderInteractor $order): Response
    {
        return Inertia::render('public/order', $order->execute($code));
    }

    public function nameGuests(Request $request, string $code, NameOrderGuestsInteractor $name): RedirectResponse
    {
        $name->execute($code, NameGuestsRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Guest names saved.');
    }

    public function orderPdf(string $code, DownloadOrderTicketsInteractor $download): HttpResponse
    {
        return TicketController::file($download->execute($code));
    }

    /** Where the gateway sends the buyer back, with the result. */
    public function paymentReturn(Request $request, ConfirmTicketPaymentInteractor $confirm): RedirectResponse
    {
        $order = $confirm->execute($request->all());

        return redirect('/orders/'.$order->code);
    }

    /** Where the gateway tells the server directly, in case the buyer never comes back. */
    public function paymentNotify(Request $request, ConfirmTicketPaymentInteractor $confirm): HttpResponse
    {
        $confirm->execute($request->all());

        return response('OK');
    }
}
